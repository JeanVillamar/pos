<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../api/config/env.php';

require_once __DIR__ . '/../api/models/get.model.php';
require_once __DIR__ . '/../api/models/connection.php';
require_once __DIR__ . '/../api/models/SecuencialModel.php';

require_once __DIR__ . '/../cms/controllers/secret.controller.php';
require_once __DIR__ . '/../cms/controllers/curl.controller.php';
require_once __DIR__ . '/../cms/controllers/apiclient.controller.php';
require_once __DIR__ . '/../cms/controllers/xml.controller.php';
require_once __DIR__ . '/../cms/controllers/xmlsigner.controller.php';
require_once __DIR__ . '/../cms/controllers/sri.controller.php';
require_once __DIR__ . '/../cms/controllers/csrf.controller.php';
require_once __DIR__ . '/../cms/controllers/session.controller.php';
require_once __DIR__ . '/../cms/controllers/ajaxguard.controller.php';
require_once __DIR__ . '/../cms/controllers/uploadvalidator.controller.php';
require_once __DIR__ . '/../cms/controllers/httpguard.controller.php';
require_once __DIR__ . '/../cms/controllers/secuencialreuse.controller.php';
require_once __DIR__ . '/../cms/controllers/invoiceretry.controller.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
