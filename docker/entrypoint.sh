#!/bin/sh
# Starts the web server of one client and the queue that retries its invoices.
set -eu

for name in POS_URL DB_HOST DB_DATABASE DB_USER DB_PASS API_TOKEN POS_APP_KEY; do
	eval "value=\${$name:-}"
	if [ -z "$value" ]; then
		echo "Falta $name en cliente.env" >&2
		exit 1
	fi
done

cd /var/www/pos

# The volumes arrive empty and owned by root the first time
for dir in cms/xml cms/views/assets/files certificados; do
	chown www-data:www-data "$dir"
done
chmod 700 certificados

# Door of the requests (puerta.php), always open at the start
install -d -o www-data -g www-data /run/pos
rm -f /run/pos/cerrado
install -o www-data -g www-data -m 600 /dev/null /run/pos/peticiones

# Same user and container as the web server: both share the lock files
(
	while sleep 300; do
		# A restored copy must not send the documents of the original again (pos.sh activar)
		[ "${POS_COLA:-}" != "pausada" ] || continue
		setpriv --reuid=www-data --regid=www-data --init-groups \
			php cms/workers/reprocesar_facturas.php || echo "reprocesar_facturas: codigo $?"
	done
) &

exec apache2-foreground
