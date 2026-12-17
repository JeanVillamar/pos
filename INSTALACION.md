# Instalar el POS para un cliente

Cada cliente tiene su propio contenedor, su base de datos, su usuario de MySQL y sus secretos. Todos comparten un solo MySQL. El script `deploy/pos.sh` crea, actualiza, respalda y restaura.

```
Internet ── túnel o proxy HTTPS ── 127.0.0.1:8101 ── pos-cliente1 ─┐
                                └─ 127.0.0.1:8102 ── pos-cliente2 ─┴─ pos-mysql
```

La API solo escucha dentro de cada contenedor: no se llega a ella desde internet, desde el servidor ni desde otro cliente.

## Preparar el servidor (una vez)

Hace falta Docker con Compose 2, `git` y `openssl`.

1. Descargar el código con su submódulo:

   ```bash
   git clone --recurse-submodules <repositorio> pos
   cd pos
   ```

2. Levantar MySQL con una clave propia. Guardarla en un gestor de contraseñas: solo se usa al crear el volumen.

   ```bash
   POS_MYSQL_ROOT="$(openssl rand -hex 24)"; echo "$POS_MYSQL_ROOT"
   POS_MYSQL_ROOT="$POS_MYSQL_ROOT" docker compose -f deploy/servidor/docker-compose.yml up -d
   ```

   MySQL reserva 512 MB para tener a mano los datos en uso. En un servidor solo para el POS conviene cerca de un cuarto de la memoria: agregar `POS_MYSQL_MEMORIA=2G` delante de `docker compose`.

3. Programar el respaldo diario con `crontab -e`, con el mismo usuario que crea los clientes:

   ```cron
   0 3 * * * /ruta/pos/deploy/pos.sh respaldar --todos >> $HOME/pos-respaldos.log 2>&1
   ```

En la computadora de desarrollo ya existe `mysql-dev`. No levantar el de `deploy/servidor`; usar:

```bash
export POS_MYSQL=mysql-dev POS_RED=dev-shared
```

## Crear un cliente

```bash
deploy/pos.sh crear tienda1 --nombre "Tienda Uno" --correo admin@tienda1.com \
  --url https://tienda1.midominio.com --puerto 8101 --ruc 1790000000001
```

Al terminar muestra la clave del superadministrador **una sola vez**. Cada cliente usa un puerto distinto.

Después, dentro del sistema:

1. Cambiar la clave en **Admins**.
2. **Sucursales**: dirección, RUC e *Id Local* (el número de establecimiento del SRI).
3. **Información**: datos del emisor, logo, certificado `.p12` y su clave.
4. **Correo**: la cuenta del negocio.
5. Categorías, productos, compras, y abrir caja.
6. Hacer una venta con factura en pruebas y comprobar que llega a AUTORIZADO.

Si el correo sale por un servidor SMTP de la red local, agregar `POS_SMTP_ALLOW_PRIVATE=1` a `~/pos-clientes/tienda1/cliente.env` y ejecutar `deploy/pos.sh activar tienda1` para aplicarlo. Permite cualquier dirección privada, no solo la de ese servidor: usarlo únicamente si se confía en quien administra el correo de ese cliente.

Para emitir facturas reales, con las de prueba ya cerradas, poner `POS_SRI_AMBIENTE=2` en `~/pos-clientes/tienda1/cliente.env` y ejecutar `deploy/pos.sh actualizar tienda1`.

## Publicarlo

El túnel o proxy debe entregar la dirección del cliente a `http://127.0.0.1:<puerto>`. No abrir esos puertos en el router ni publicar MySQL.

## Actualizar

```bash
git pull && git submodule update --init
deploy/pos.sh actualizar tienda1
```

Construye la imagen, detiene al cliente, respalda, aplica las migraciones que falten y vuelve a arrancar. Hay un corte breve: hacerlo fuera del horario de venta, y probar primero con un cliente de prueba. El código no puede tener cambios sin commit: la imagen se construye solo con lo que está en el commit, para poder volver a esa versión.

### Si una actualización falla

- **Al construir o al respaldar:** el cliente sigue con la versión anterior.
- **En una migración, o si la versión nueva no arranca:** la base ya cambió y MySQL no deshace los cambios de estructura, así que hay que volver al respaldo que el script acaba de hacer. El script muestra ese respaldo y la versión anterior:

  1. Copiar ese respaldo fuera de la carpeta del cliente.
  2. `docker rm -f pos-tienda1`
  3. Mover `~/pos-clientes/tienda1` a otro sitio, sin borrarla.
  4. Eliminar la base `pos_tienda1` y el usuario `pos_tienda1` en MySQL.
  5. Volver al código anterior (`git checkout <versión>` y `git submodule update`).
  6. `deploy/pos.sh restaurar <respaldo>`
  7. `deploy/pos.sh activar tienda1`

## Respaldos

```bash
deploy/pos.sh respaldar tienda1
deploy/pos.sh restaurar /ruta/tienda1-20261216-030000.tar.gz
deploy/pos.sh estado
```

Cada respaldo lleva la base, los XML y PDF, las imágenes, las firmas y `cliente.env`. Se conservan 14 por cliente en `~/pos-clientes/<cliente>/respaldos`. Mientras se hace, terminan las peticiones en curso, el cliente queda en pausa unos segundos y las nuevas esperan. Justo después `estado` puede mostrar `unhealthy` hasta medio minuto.

- **Están en el mismo disco que el sistema.** Hay que copiarlos también a otro equipo o a la nube: si el disco muere, se pierde todo.
- **Contienen la firma electrónica y las claves.** Cifrarlos antes de sacarlos del servidor.
- Restaurar nunca pisa un cliente existente. Conviene ensayarlo de vez en cuando en otra computadora.
- **Un cliente restaurado arranca sin reintentar facturas**, para que un ensayo no repita envíos al SRI ni correos. Si reemplaza al original, y ese ya no funciona, ejecutar `deploy/pos.sh activar <cliente>`. Lo emitido después del respaldo no está en la copia: antes de activarla, comprobar en el portal del SRI el último número autorizado, y tener en cuenta que una factura que quedó pendiente puede enviar su correo otra vez. En un ensayo no hay que activarlo, facturar ni usar «Reenviar al SRI»: la firma y los datos son reales.

## Límites conocidos

- El código dentro del contenedor es de solo lectura para el servidor web. Las páginas y módulos *personalizados* no se pueden crear desde el CMS; las dinámicas, sí.
- Las imágenes antiguas no se borran solas: `docker images pos` las lista.
- Si el script dice que hay otra operación en curso tras un corte de luz, borrar `~/pos-clientes/.bloqueo`.
- Los respaldos por cliente no incluyen los usuarios de MySQL: `restaurar` los vuelve a crear.
