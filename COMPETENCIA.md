# Análisis de competencia y mejoras pendientes

Revisión del 2026-12-14: POS con facturación electrónica SRI para pymes en Ecuador.

**Advertencia sobre las fuentes:** los precios y las funciones vienen de las páginas de cada proveedor, de directorios (Capterra, GetApp) y de blogs comerciales. No son cifras verificadas con cada empresa. Confirmarlas antes de usarlas para fijar precios.

## 1. El mercado en una frase

Facturar electrónicamente ya es un commodity barato. Hay planes desde unos pocos dólares al año y el SRI ofrece un facturador gratuito. La competencia se decide por **cuánto le resuelve el POS al negocio**:

- vender rápido;
- no cortarse sin internet;
- cobrar con tarjeta o QR;
- controlar el inventario;
- enviar el comprobante por WhatsApp;
- dejarle todo listo al contador.

## 2. Competidores y precios publicados

| Competidor | Modelo de cobro | Precio publicado | Lo que destacan |
|---|---|---|---|
| **Siigo Contífico** | Suscripción anual | POS con facturación electrónica a $292,80 al año + IVA. Planes de solo facturación desde $5,99 al mes. Plan gratuito de 24 documentos al año | POS que funciona offline, varias bodegas, pagos con tarjeta y QR, app móvil y contabilidad integrada |
| **Alegra** | Suscripción mensual | Desde $29,99 según Capterra (sin precio de Ecuador confirmado) | Nube, integración con el SRI, contabilidad, app móvil |
| **Cobra** | Freemium mensual | Plan «Barrio» gratis (1 caja, 100 ventas al mes). Plan «Sucursal» a $12 al mes, ilimitado | POS en la nube, inventario, sincronización entre equipos |
| **Mivio** | Mensual | POS desde $16 al mes, con facturación SRI desde $18,50 + IVA | Facturación, POS e inventario |
| **KOBRA / Wanqara** | Mensual | Desde $5–6 al mes | Precio de entrada bajo |
| **Clouget** | Licencia perpetua | Pago único de $199, sin mensualidad ni cobro por documento | Facturas ilimitadas y sin cuota |
| **AZUR / Quipuy / Ecuasof / Mi Facturación Fácil** | Anual | Desde $6 a $30 al año | Facturación barata, con ERP o contabilidad en algunos |
| **POSMOVI** | App | — | Envío de proforma o venta por WhatsApp, módulo offline |
| **Dátil** | — | No publicado | API de facturación y app POS |
| **Facturador del SRI** | Gratis | $0 (la firma electrónica se paga aparte) | Opción mínima, sin POS ni inventario |

## 3. Dónde estamos hoy

**Lo que ya tenemos:**
- POS web con caja, apertura y cierre.
- Catálogo, compras y stock.
- Gastos y clientes.
- Varias sucursales y roles.
- Factura electrónica SRI con RIDE y correo.
- Informes con gráficos.
- Pagos en efectivo y transferencia.
- Seguridad endurecida: ver `PRODUCCION.md`.

**Lo que falta frente a la competencia** (verificado en el código):
- Notas de crédito, notas de débito y retenciones.
- Guías de remisión y liquidaciones de compra.
- Proformas o cotizaciones.
- Ventas a crédito y cuentas por cobrar.
- Kardex e inventario por bodega.
- Lectura con lector de códigos de barras en el POS.
- Pagos con tarjeta y QR.
- Envío por WhatsApp.
- Exportación a Excel.
- Operación offline.
- App móvil.
- Un modelo de precios.

## 4. Mejoras pendientes, por prioridad

### P0: obligatorias para vender legalmente y sin riesgo

1. ✅ **Notas de crédito electrónicas — implementadas** (total y parcial, con stock y egreso de caja; ver `PRODUCCION.md`). Quedan fuera los descuentos posteriores sin devolución, las notas de débito y la anulación por plazo. Contexto original: sin ellas no se podía corregir una factura autorizada. La anulación también tiene un plazo en el SRI: las fuentes dicen hasta el día 7 o el día 10 del mes siguiente, según la resolución. Confirmar la regla vigente.
2. **Transmisión inmediata al SRI y cola de reintentos.**
   - Según varias fuentes, desde enero de 2026 los comprobantes se transmiten en el momento de emitirlos (Resolución NAC-DGERCGC25-00000017) y se eliminó el margen de 4 días hábiles. La multa citada va de 1 a 30 salarios básicos.
   - Hoy el worker sí envía de inmediato, pero si el SRI o el internet caen, la factura queda `PENDIENTE` sin reintento (punto 17 de `PRODUCCION.md`).
   - Falta un reintento automático con alertas, más un panel de facturas no autorizadas con un botón de reenviar.
3. **Recalcular los totales en el servidor**: hoy se confía en los que manda el navegador (`PRODUCCION.md`).

### P1: necesarias para competir (todos los rivales serios las tienen)

4. **Modo offline** (ver «Operación sin internet» en `PRODUCCION.md`). Con la transmisión inmediata, «offline» significa seguir vendiendo y transmitir apenas vuelve la conexión, con alertas, no esperar días.
5. **Lector de códigos de barras y búsqueda rápida en el POS**: campo con foco permanente, Enter para agregar y soporte de balanza por peso.
6. **Más formas de pago y pagos mixtos**: tarjeta (datáfono, con referencia del voucher), QR (DeUna, por ejemplo), y pago dividido en efectivo más tarjeta. Cuadre de caja por método.
7. **Envío del comprobante por WhatsApp** (enlace al RIDE o PDF) además del correo. Es lo que el cliente final realmente abre.
8. **Ventas a crédito y cuentas por cobrar**: abonos, saldo por cliente y recordatorios.
9. **Proformas y cotizaciones** que se conviertan en venta con un clic.
10. **Inventario serio**:
    - kardex con costo promedio;
    - varias bodegas y transferencias entre sucursales;
    - alertas de stock mínimo;
    - lotes y caducidad, para farmacias y alimentos.
11. **Retenciones, liquidaciones de compra y guías de remisión** electrónicas, para clientes que llevan contabilidad.
12. **POS usable desde el celular o la tablet**: diseño responsive o PWA instalable.
13. **Exportar a Excel**: ventas, compras e IVA, y un paquete listo para el contador (base del ATS y del formulario 104).

### P2: para que el producto sea atractivo

14. **Onboarding en minutos**:
    - asistente que pida RUC, firma `.p12` y primer producto;
    - prueba con el ambiente de pruebas del SRI;
    - importación de productos desde Excel.
15. **Modelo de precios competitivo.** El mercado va de gratis a unos $25 al mes. Propuesta para evaluar:
    - plan gratis limitado, como Cobra;
    - plan por sucursal de $10–15 al mes con comprobantes ilimitados;
    - opción de licencia perpetua para quienes no quieren mensualidades, como Clouget.
16. **Panel del dueño desde el celular**: ventas del día por sucursal, top de productos, margen y alertas.
17. **Fidelización**: puntos o descuentos por cliente frecuente y cupones.
18. **Verticales**:
    - restaurantes: mesas, comandas a cocina y propinas (`propina` ya aparece en el código);
    - farmacias: lotes y caducidad;
    - ferreterías: unidades y fracciones.
19. **Integraciones**: tienda en línea (Shopify o WooCommerce) con inventario sincronizado, y API pública.
20. **Impresión térmica confiable**: hoy depende de un servicio local en `localhost/pos/printer` y hay una URL de ngrok sin uso en el código. Hacen falta impresión desde el navegador (ESC/POS o QZ Tray) y ticket con QR de la clave de acceso.

## 5. Posicionamiento sugerido

No conviene competir por precio de facturación (ahí ya hay ofertas gratuitas). La propuesta: **un POS que nunca se detiene** (offline con transmisión automática al SRI), **rápido en caja** (lector, pagos mixtos, WhatsApp), **multisucursal real** (stock y caja por sucursal, que ya existe) y **listo para el contador** (Excel/ATS). Con P0 y P1 cubiertos estaríamos al nivel de Siigo Contífico a un precio menor.

## Fuentes

- [AZUR](https://azur.com.ec/), [Mivio](https://mivioec.com/), [Wanqara](https://wanqara.com/), [Ecuasof](https://ecuasof.com/), [Clouget](https://pos.clouget.com/), [KOBRA](https://appkobra.com/), [Mi Facturación Fácil](https://www.mifacturacionfacil.com/), [Quipuy](https://quipuy.com/), [DigitalServer POS](https://pos.digitalserver.com.ec/)
- [Cobra — guía SRI 2026](https://facturacobra.com/blog/facturacion-electronica-sri-guia-practica-para-tu-negocio-en-ecuador/)
- [Siigo Contífico — POS](https://www.siigo.com/ec/sistema-punto-de-venta/), [planes](https://www.siigo.com/ec/planes/), [POS con inventario 2026](https://www.siigo.com/ec/blog/tecnologia-e-innovacion/sistema-pos-con-inventario-ecuador/), [funcionalidades](https://www.siigo.com/ec/funcionalidades-de-contifico/)
- [Alegra POS en Capterra](https://www.capterra.com/p/245895/Alegra-POS/), [Alegra en Guía de Software](https://www.guiadesoftware.com/software/alegra)
- [Cobra en GetApp](https://www.getapp.com/all-software/a/cobra-3/), [POSMOVI en App Store](https://apps.apple.com/us/app/posmovi-factura-electronica/id1348795307), [Dátil POS en App Store](https://apps.apple.com/cn/app/datil-pos/id6444320158)
- Transmisión inmediata 2026: [Ecuafact](https://ecuafact.com/blog/obligatoriedad-facturacion-electronica-ecuador-2026), [Ecufacturas](https://ecufacturas.com/noticias/facturacion-electronica-en-linea-tiempo-real-sri-2026.html), [Advise](https://advise.ec/guias/facturacion-electronica-ecuador-2026/), [Factuplan](https://factuplan.com.ec/blog/factura-electronica-emitirse-mismo-dia-ecuador). Confirmar en [sri.gob.ec](https://www.sri.gob.ec).
