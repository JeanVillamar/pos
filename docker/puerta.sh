#!/bin/sh
# cerrar: new requests wait, and it returns when the ones under way are done. abrir: they go on.
set -eu

case "${1:-}" in
	cerrar)
		touch /run/pos/cerrado
		flock -w 30 /run/pos/peticiones true || { rm -f /run/pos/cerrado; exit 1; }
		;;
	abrir) rm -f /run/pos/cerrado ;;
	*) exit 2 ;;
esac
