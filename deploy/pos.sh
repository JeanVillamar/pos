#!/usr/bin/env bash
# Installations of the POS on this server, one per client. See INSTALACION.md.
set -euo pipefail

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CLIENTES="${POS_CLIENTES:-$HOME/pos-clientes}"
RESPALDOS_MAX=14

uso() {
	cat <<'AYUDA'
Uso: deploy/pos.sh <orden>

  crear <cliente> --nombre "Negocio" --correo admin@negocio.com --url https://pos.negocio.com --puerto 8101 [--ruc 1790000000001]
  actualizar <cliente>            instala la version de esta copia del codigo (respalda antes)
  respaldar <cliente>|--todos
  restaurar <respaldo.tar.gz>     solo si el cliente no existe en este servidor; queda con los envios en pausa
  activar <cliente>               reanuda los envios automaticos de un cliente restaurado
  estado

Los datos de cada cliente quedan en ~/pos-clientes/<cliente> (o en POS_CLIENTES).
Para crear o restaurar: POS_MYSQL es el contenedor de MySQL (pos-mysql) y POS_RED su red (pos-db).
AYUDA
}

error() {
	echo "Error: $*" >&2
	exit 1
}

aviso() {
	echo "==> $*" >&2
}

# ---------- client files ----------

validar_cliente() {
	[[ "$1" =~ ^[a-z][a-z0-9-]{1,19}$ && "$1" != *- ]] || error "el cliente debe tener de 2 a 20 letras minusculas, numeros o guiones"
}

# Value of a variable of a cliente.env (read, never executed)
leer() {
	sed -n "s/^$2=//p" "$1" | head -n 1
}

# Loads the installation of a client into the variables the other functions use
cargar() {
	validar_cliente "$1"
	CARPETA="$CLIENTES/$1"
	ENV="$CARPETA/cliente.env"
	[ -f "$ENV" ] || error "no existe la instalacion $1 en $CLIENTES"
	CLIENTE="$1"
	BASE="$(leer "$ENV" DB_DATABASE)"
	MYSQL="$(leer "$ENV" DB_HOST)"
	[[ "$BASE" =~ ^pos_[a-z0-9_]+$ ]] || error "DB_DATABASE no es valida en $ENV"
}

version_instalada() {
	cat "$CARPETA/version" 2>/dev/null || true
}

compose() {
	POS_CLIENTE="$CLIENTE" POS_CARPETA="$CARPETA" POS_VERSION="$(version_instalada)" \
		POS_PUERTO="$(leer "$ENV" POS_PUERTO)" POS_RED="$(leer "$ENV" POS_RED)" \
		docker compose -f "$RAIZ/deploy/docker-compose.yml" "$@"
}

# One operation at a time on this server
bloquear() {
	mkdir -p "$CLIENTES"
	chmod 700 "$CLIENTES"
	mkdir "$CLIENTES/.bloqueo" 2>/dev/null || error "hay otra operacion en curso; si no es asi, borrar la carpeta $CLIENTES/.bloqueo"
	trap terminar EXIT
}

TEMPORAL=""
INCOMPLETA=""
PAUSADO=""
VOLVER=""
# What this run has created: the only things deshacer may remove
CREADA_CARPETA=""
CREADA_BASE=""
CREADO_USUARIO=""
terminar() {
	reanudar || true
	if [ -n "$INCOMPLETA" ]; then
		deshacer
	fi
	if [ -n "$VOLVER" ]; then
		echo "$VOLVER" >&2
	fi
	rmdir "$CLIENTES/.bloqueo" 2>/dev/null || true
	if [ -n "$TEMPORAL" ]; then
		rm -rf "$TEMPORAL"
	fi
}

# PAUSADO is kept if it fails, so that the exit tries again
reanudar() {
	[ -n "$PAUSADO" ] || return 0
	if [ "$(docker inspect -f '{{.State.Paused}}' "$PAUSADO" 2>/dev/null)" = "true" ] && ! docker unpause "$PAUSADO" > /dev/null; then
		echo "Error: sigue en pausa: docker unpause $PAUSADO" >&2
		return 1
	fi
	# If it cannot be opened, the door opens by itself in a minute
	puerta abrir "$PAUSADO" || true
	PAUSADO=""
}

# puerta cerrar|abrir <container>: see docker/puerta.sh
puerta() {
	docker exec "$2" sh /usr/local/lib/pos/puerta.sh "$1"
}

# Removes what a failed crear or restaurar has just created, so it can be repeated
deshacer() {
	aviso "no se completo: se deshace lo creado para $CLIENTE"
	[ -z "$CREADA_BASE" ] || mysql_root -e "DROP DATABASE IF EXISTS \`$BASE\`" || true
	[ -z "$CREADO_USUARIO" ] || mysql_root -e "DROP USER IF EXISTS '$BASE'@'%'" || true
	[ -n "$CREADA_CARPETA" ] || return 0
	# As root: the files may belong to the web user
	docker run --rm --network none --entrypoint sh -v "$CARPETA:/cliente" "pos:$INCOMPLETA" -c 'rm -rf /cliente/datos' || true
	rm -rf "$CARPETA"
}

# ---------- MySQL ----------

# The root password stays inside the MySQL container
mysql_root() {
	docker exec -i "$MYSQL" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot --default-character-set=utf8mb4 "$@"' sh "$@"
}

comprobar_mysql() {
	[ "$(docker inspect -f '{{.State.Running}}' "$MYSQL" 2>/dev/null)" = "true" ] || error "el contenedor de MySQL $MYSQL no esta encendido"
	local diferencia
	diferencia="$(mysql_root -N -e "SELECT TIMEDIFF(NOW(), UTC_TIMESTAMP())")" || error "no se pudo entrar a MySQL en $MYSQL"
	[ "$diferencia" = "00:00:00" ] || error "MySQL debe trabajar en UTC (ver INSTALACION.md)"
}

# hay_filas <query> [database]. A query that fails is not an empty answer
hay_filas() {
	local filas
	filas="$(mysql_root -N -e "$1" ${2:+"$2"})" || error "no se pudo consultar MySQL en $MYSQL"
	[ -n "$filas" ]
}

# The installation must be new: folder, port, database and user
no_existe() {
	[ ! -e "$CARPETA" ] || error "ya existe $CARPETA"
	! grep -qsx "POS_PUERTO=$1" "$CLIENTES"/*/cliente.env || error "otro cliente usa el puerto $1"
	comprobar_mysql
	! hay_filas "SELECT 1 FROM information_schema.schemata WHERE schema_name = '$BASE'" || error "ya existe la base $BASE"
	! hay_filas "SELECT 1 FROM mysql.user WHERE user = '$BASE'" || error "ya existe el usuario $BASE en MySQL"
}

# Text as a MySQL string
texto() {
	# sed, because bash 3.2 (macOS) and 5 quote ${x//a/b} differently
	printf "'%s'" "$(printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e "s/'/''/g")"
}

crear_base() {
	local clave
	clave="$(leer "$ENV" DB_PASS)"
	[[ "$clave" =~ ^[0-9a-f]{32,}$ ]] || error "DB_PASS no es valida en $ENV"

	# One by one: each is ours only if its CREATE worked
	mysql_root -e "CREATE DATABASE \`$BASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
	CREADA_BASE=1
	mysql_root <<-SQL
		CREATE USER '$BASE'@'%' IDENTIFIED BY '$clave';
	SQL
	CREADO_USUARIO=1
	# "_" is a wildcard in GRANT
	mysql_root <<-SQL
		GRANT SELECT, INSERT, UPDATE, DELETE ON \`${BASE//_/\\_}\`.* TO '$BASE'@'%';
	SQL
}

# Applies the migrations this database does not have yet, in order
migrar() {
	local archivo nombre
	mysql_root "$BASE" -e "CREATE TABLE IF NOT EXISTS migraciones (nombre VARCHAR(190) NOT NULL PRIMARY KEY, aplicada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)"

	for archivo in "$RAIZ"/migrations/*.sql; do
		nombre="$(basename "$archivo")"
		if hay_filas "SELECT 1 FROM migraciones WHERE nombre = $(texto "$nombre")" "$BASE"; then
			continue
		fi
		aviso "migracion $nombre"
		mysql_root "$BASE" < "$archivo" > /dev/null || error "fallo la migracion $nombre: $CLIENTE queda apagado"
		mysql_root "$BASE" -e "INSERT INTO migraciones (nombre) VALUES ($(texto "$nombre"))"
	done
}

# ---------- image ----------

# Builds the image of this copy of the code and prints its version. The image comes from
# the commit, not from the folder: what is not in it would be missing in the next build
construir() {
	local version submodulo
	[ -f "$RAIZ/cms/GeneratePDFfromXML/facturapdf.php" ] || error "falta el submodulo: git submodule update --init"
	# This runs inside $( ), where bash ignores set -e: every step checks itself
	version="$(git -C "$RAIZ" rev-parse --short=12 HEAD)" || error "$RAIZ no es una copia de git"
	CONTEXTO="$RAIZ"
	# The new files of migrations and database count: they are applied from the folder
	if [ -n "$(git -C "$RAIZ" status --porcelain --untracked-files=no --ignore-submodules=all; git -C "$RAIZ" status --porcelain --untracked-files=all -- migrations database)" ]; then
		# Without a commit there is no way back to this version
		[ "${POS_SIN_COMMIT:-}" = "1" ] || error "hay cambios sin commit en $RAIZ (para pruebas: POS_SIN_COMMIT=1)"
		version="$version-modificada"
	else
		submodulo="$(git -C "$RAIZ" rev-parse HEAD:cms/GeneratePDFfromXML)" || error "el commit no tiene el submodulo"
		CONTEXTO="$(mktemp -d)" || error "no se pudo crear una carpeta temporal"
		trap 'rm -rf "$CONTEXTO"' EXIT
		git -C "$RAIZ" archive HEAD | tar -xpf - -C "$CONTEXTO" || error "no se pudo copiar el codigo"
		git -C "$RAIZ/cms/GeneratePDFfromXML" archive --prefix=cms/GeneratePDFfromXML/ "$submodulo" | tar -xpf - -C "$CONTEXTO" \
			|| error "el submodulo no esta al dia: git submodule update --init"
	fi
	aviso "construyendo la version $version"
	docker build -q -f "$CONTEXTO/docker/Dockerfile" -t "pos:$version" "$CONTEXTO" > /dev/null || error "no se pudo construir la imagen"
	echo "$version"
}

arrancar() {
	aviso "arrancando pos-$CLIENTE"
	compose up -d --wait --wait-timeout 120 || error "pos-$CLIENTE no responde: docker logs pos-$CLIENTE"
}

# ---------- orders ----------

crear() {
	local nombre="" correo="" url="" puerto="" ruc="" version clave hash
	[ $# -ge 1 ] || { uso; exit 1; }
	CLIENTE="$1"
	shift
	while [ $# -gt 0 ]; do
		[ $# -ge 2 ] || error "falta el valor de $1"
		case "$1" in
			--nombre) nombre="$2" ;;
			--correo) correo="$2" ;;
			--url) url="${2%/}" ;;
			--puerto) puerto="$2" ;;
			--ruc) ruc="$2" ;;
			*) error "opcion desconocida: $1" ;;
		esac
		shift 2
	done

	validar_cliente "$CLIENTE"
	[ -n "$nombre" ] || error "falta --nombre"
	[[ "$correo" =~ ^[^[:space:]@\'\"\\]+@[^[:space:]@\'\"\\]+\.[^[:space:]@\'\"\\]+$ ]] || error "falta --correo o no es valido"
	[[ "$url" =~ ^https?://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || error "falta --url o no es valida (https://pos.negocio.com)"
	[[ "$puerto" =~ ^[0-9]{4,5}$ ]] || error "falta --puerto o no es valido"
	[[ -z "$ruc" || "$ruc" =~ ^[0-9]{13}$ ]] || error "el RUC tiene 13 digitos"

	bloquear
	CARPETA="$CLIENTES/$CLIENTE"
	ENV="$CARPETA/cliente.env"
	BASE="pos_${CLIENTE//-/_}"
	MYSQL="${POS_MYSQL:-pos-mysql}"
	no_existe "$puerto"

	version="$(construir)"
	INCOMPLETA="$version"

	mkdir "$CARPETA"
	CREADA_CARPETA=1
	mkdir -p "$CARPETA/datos/xml" "$CARPETA/datos/archivos" "$CARPETA/datos/certificados" "$CARPETA/respaldos"
	chmod 700 "$CARPETA"
	echo "$version" > "$CARPETA/version"
	(
		umask 077
		cat > "$ENV" <<-VARIABLES
			# Secretos de $CLIENTE. Sin POS_APP_KEY no se pueden leer la firma ni el correo guardados.
			POS_CLIENTE=$CLIENTE
			POS_URL=$url
			POS_PUERTO=$puerto
			POS_RED=${POS_RED:-pos-db}
			# 1 = pruebas del SRI, 2 = produccion
			POS_SRI_AMBIENTE=1
			POS_TRUST_PROXY_HTTPS=1
			APP_ENV=production
			DB_HOST=$MYSQL
			DB_DATABASE=$BASE
			DB_USER=$BASE
			DB_PASS=$(openssl rand -hex 24)
			API_TOKEN=$(openssl rand -hex 32)
			POS_APP_KEY=$(openssl rand -hex 32)
		VARIABLES
	)

	aviso "creando la base $BASE"
	crear_base
	mysql_root "$BASE" < "$RAIZ/database/schema.sql"
	mysql_root "$BASE" < "$RAIZ/database/catalogo.sql"
	migrar

	clave="$(openssl rand -hex 8)"
	hash="$(printf '%s' "$clave" | docker run --rm -i --entrypoint php "pos:$version" -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);')"
	mysql_root "$BASE" <<-SQL
		SET NAMES utf8mb4;
		INSERT INTO offices (id_office, title_office, dni_office, company_name_office, id_local_office, email_office, date_created_office)
		VALUES (1, 'Matriz', $(texto "$ruc"), $(texto "$nombre"), 1, $(texto "$correo"), CURDATE());
		INSERT INTO informations (name_information, name_comercial_information, ruc_information, email_information, id_office_information, date_created_information)
		VALUES ($(texto "$nombre"), $(texto "$nombre"), $(texto "$ruc"), $(texto "$correo"), 1, CURDATE());
		INSERT INTO clients (dni_client, dni_type_client, name_client, surname_client, id_office_client, date_created_client)
		VALUES ('9999999999999', 'VENTA A CONSUMIDOR FINAL', 'Consumidor', 'Final', 1, CURDATE());
		INSERT INTO folders (id_folder, name_folder, size_folder, max_upload_folder, url_folder, date_created_folder)
		VALUES (1, 'Server', '200000000000', '20000000', $(texto "$url"), CURDATE());
		INSERT INTO admins (email_admin, password_admin, rol_admin, permissions_admin, status_admin, title_admin, symbol_admin, color_admin, name_admin, id_office_admin, date_created_admin)
		VALUES ($(texto "$correo"), $(texto "$hash"), 'superadmin', '{"todo":"on"}', 1, $(texto "$nombre"), '<i class="bi bi-shop"></i>', '#4d5ddb', 'Administrador', 0, CURDATE());
	SQL

	INCOMPLETA=""

	# Before starting: the password must not be lost if the container fails
	cat <<-FIN

		Instalacion $CLIENTE creada en http://127.0.0.1:$puerto
		  Direccion publica: $url
		  Usuario:           $correo
		  Clave:             $clave   (no se vuelve a mostrar; cambiarla al entrar)
		  Datos y secretos:  $CARPETA

	FIN
	arrancar
	echo "pos-$CLIENTE en marcha"
}

actualizar() {
	[ $# -eq 1 ] || { uso; exit 1; }
	local version anterior respaldo
	bloquear
	cargar "$1"
	comprobar_mysql
	anterior="$(version_instalada)"
	version="$(construir)"
	# The requests under way finish first. A version without door, or one that does not answer, just stops
	puerta cerrar "pos-$CLIENTE" 2> /dev/null || true
	compose stop
	if ! respaldo="$(guardar_respaldo)"; then
		# The same container, not a new one: its image may have been rebuilt
		docker start "pos-$CLIENTE" > /dev/null || true
		error "no se actualizo porque fallo el respaldo: $CLIENTE sigue en $anterior"
	fi
	# From here the previous version may not understand the database
	VOLVER="$CLIENTE no termino de actualizarse. Para volver a la version $anterior, con el respaldo $respaldo: INSTALACION.md, Si una actualizacion falla"
	migrar
	echo "$version" > "$CARPETA/version"
	arrancar
	VOLVER=""
	echo "pos-$CLIENTE paso de $anterior a $version. Respaldo previo: $respaldo"
}

# Writes the backup of the loaded client and prints its path
guardar_respaldo() {
	local archivo temporal version
	version="$(version_instalada)"
	archivo="$CARPETA/respaldos/$CLIENTE-$(date +%Y%m%d-%H%M%S).tar.gz"
	temporal="$(mktemp -d "$CARPETA/respaldos/.parcial.XXXXXX")" || error "no se puede escribir en $CARPETA/respaldos"
	aviso "respaldando $CLIENTE"

	# The database first: the files it names already exist when they are copied
	if ! docker exec "$MYSQL" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --no-tablespaces --default-character-set=utf8mb4 "$1"' sh "$BASE" > "$temporal/base.sql" \
		|| ! tail -n 1 "$temporal/base.sql" | grep -q '^-- Dump completed'; then
		rm -rf "$temporal"
		error "no se pudo volcar la base $BASE"
	fi

	# As root, because the certificates are only readable by the web user
	if ! docker run --rm --network none --entrypoint sh -v "$CARPETA:/cliente:ro" -v "$temporal:/salida" "pos:$version" -c '
		set -e
		tar -czf /salida/todo.tar.gz -C /salida base.sql -C /cliente cliente.env version datos
		tar -tzf /salida/todo.tar.gz > /dev/null
		chown "$1" /salida/todo.tar.gz
		chmod 600 /salida/todo.tar.gz' sh "$(id -u):$(id -g)"; then
		rm -rf "$temporal"
		error "no se pudieron copiar los archivos de $CLIENTE"
	fi

	mv "$temporal/todo.tar.gz" "$archivo" || error "no se pudo guardar $archivo"
	rm -rf "$temporal"

	ls -1 "$CARPETA/respaldos/$CLIENTE"-*.tar.gz | sort -r | tail -n +$((RESPALDOS_MAX + 1)) | while read -r viejo; do
		rm -f "$viejo"
	done
	echo "$archivo"
}

# Pauses the client for a few seconds, so the files are the ones its database names
respaldar_cliente() {
	local fallo=0
	if [ "$(docker inspect -f '{{.State.Status}}' "pos-$CLIENTE" 2>/dev/null)" = "running" ]; then
		PAUSADO="pos-$CLIENTE"
		puerta cerrar "$PAUSADO" || error "$PAUSADO tiene peticiones que no terminan: repetir el respaldo"
		docker pause "$PAUSADO" > /dev/null || error "no se pudo pausar $PAUSADO"
	fi
	( trap - EXIT; guardar_respaldo ) || fallo=1
	reanudar || fallo=1
	return "$fallo"
}

respaldar() {
	[ $# -eq 1 ] || { uso; exit 1; }
	bloquear
	if [ "$1" != "--todos" ]; then
		cargar "$1"
		respaldar_cliente
		return
	fi

	local archivo fallos=0
	for archivo in "$CLIENTES"/*/cliente.env; do
		[ -f "$archivo" ] || continue
		# In a subshell: the failure of one client does not stop the others
		( trap reanudar EXIT; cargar "$(basename "$(dirname "$archivo")")"; respaldar_cliente ) || fallos=$((fallos + 1))
	done
	[ "$fallos" -eq 0 ] || error "$fallos cliente(s) sin respaldo"
}

restaurar() {
	[ $# -eq 1 ] || { uso; exit 1; }
	local archivo version puerto
	[ -f "$1" ] || error "no existe $1"
	archivo="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
	bloquear
	TEMPORAL="$(mktemp -d "$CLIENTES/.restaurar.XXXXXX")"
	tar -xzf "$archivo" -C "$TEMPORAL" cliente.env base.sql
	CLIENTE="$(leer "$TEMPORAL/cliente.env" POS_CLIENTE)"
	validar_cliente "$CLIENTE"
	CARPETA="$CLIENTES/$CLIENTE"
	ENV="$CARPETA/cliente.env"
	BASE="$(leer "$TEMPORAL/cliente.env" DB_DATABASE)"
	MYSQL="${POS_MYSQL:-pos-mysql}"
	puerto="$(leer "$TEMPORAL/cliente.env" POS_PUERTO)"
	[ "$BASE" = "pos_${CLIENTE//-/_}" ] || error "el respaldo no es valido"
	no_existe "$puerto"

	version="$(construir)"
	INCOMPLETA="$version"
	mkdir "$CARPETA"
	CREADA_CARPETA=1
	mkdir "$CARPETA/respaldos"
	chmod 700 "$CARPETA"
	docker run --rm --network none --entrypoint tar -v "$archivo:/respaldo.tar.gz:ro" -v "$CARPETA:/cliente" "pos:$version" \
		-xzpf /respaldo.tar.gz --numeric-owner -C /cliente datos
	# This server may use another MySQL container or network
	# The original may still be running: this copy does not send anything by itself
	( umask 077; sed -e "/^POS_COLA=/d" -e "s/^DB_HOST=.*/DB_HOST=$MYSQL/" -e "s/^POS_RED=.*/POS_RED=${POS_RED:-pos-db}/" "$TEMPORAL/cliente.env" > "$ENV"; echo "POS_COLA=pausada" >> "$ENV" )
	echo "$version" > "$CARPETA/version"

	aviso "restaurando la base $BASE"
	crear_base
	mysql_root "$BASE" < "$TEMPORAL/base.sql"
	migrar
	INCOMPLETA=""
	arrancar
	cat <<-FIN
		Instalacion $CLIENTE restaurada en http://127.0.0.1:$puerto
		Los reintentos de facturas estan en pausa. Si reemplaza a la original y esa ya no funciona:
		  deploy/pos.sh activar $CLIENTE
		Si es un ensayo, no activarla, no facturar en ella ni usar "Reenviar al SRI": los datos son reales.
	FIN
}

activar() {
	[ $# -eq 1 ] || { uso; exit 1; }
	local nuevo
	bloquear
	cargar "$1"
	nuevo="$(umask 077; sed "/^POS_COLA=/d" "$ENV")"
	( umask 077; printf '%s\n' "$nuevo" > "$ENV.nuevo" )
	mv "$ENV.nuevo" "$ENV"
	arrancar
	echo "pos-$CLIENTE reanudo los envios automaticos"
}

estado() {
	local archivo salud ultimo
	printf '%-20s %-26s %-24s %-40s %s\n' CLIENTE ESTADO VERSION DIRECCION "ULTIMO RESPALDO"
	for archivo in "$CLIENTES"/*/cliente.env; do
		[ -f "$archivo" ] || continue
		cargar "$(basename "$(dirname "$archivo")")"
		salud="$(docker inspect -f '{{if .State.Running}}{{.State.Health.Status}}{{else}}apagado{{end}}' "pos-$CLIENTE" 2>/dev/null)" || salud="sin contenedor"
		[ "$(leer "$ENV" POS_COLA)" != "pausada" ] || salud="$salud (envios en pausa)"
		ultimo="$(ls -1 "$CARPETA/respaldos/$CLIENTE"-*.tar.gz 2>/dev/null | sort | tail -n 1)" || true
		printf '%-20s %-26s %-24s %-40s %s\n' "$CLIENTE" "$salud" "$(version_instalada)" "$(leer "$ENV" POS_URL)" "$(basename "${ultimo:-ninguno}")"
	done
}

orden="${1:-}"
[ $# -eq 0 ] || shift
case "$orden" in
	crear | actualizar | respaldar | restaurar | activar | estado) "$orden" "$@" ;;
	*) uso; exit 1 ;;
esac
