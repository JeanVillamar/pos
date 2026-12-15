<?php

/*=============================================
Zona horaria del negocio (Ecuador, UTC-5, sin horario de verano).
Solo PHP: la sesión de MySQL no se toca porque las columnas TIMESTAMP y
CURRENT_TIMESTAMP se guardan en UTC y InvoiceRetry las lee como UTC.
=============================================*/
date_default_timezone_set("America/Guayaquil");
