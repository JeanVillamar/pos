<?php 

/*=============================================
Iniciar variables de sesión
=============================================*/

ob_start();
require_once __DIR__ . '/../controllers/session.controller.php';
require_once __DIR__ . '/../controllers/escape.helper.php';
SessionConfig::start();
require_once __DIR__ . '/../controllers/csrf.controller.php';
require_once __DIR__ . '/../controllers/ajaxguard.controller.php';
$trustedRequest = CsrfController::guardPageRequest($_SERVER["REQUEST_METHOD"] ?? "GET");

if (!$trustedRequest) {
	http_response_code(403);
}

date_default_timezone_set('America/Guayaquil');
/*=============================================
Capturar parámetros de la url (para saber si estamos en una página o no)
=============================================*/

//$_SERVER["REQUEST_URI"] obtiene la ruta completa de la URL después del dominio
//explode() divide la URL en partes usando / como separador
$routesArray = explode("/", $_SERVER["REQUEST_URI"]);
//eliminamos el primer elemento vacío
array_shift($routesArray);
// Eliminar los parámetros GET de cada segmento que van después del signo ?
foreach ($routesArray as $key => $value) {
	//elimubar los parametros gets
	$routesArray[$key] = explode("?",$value)[0];
}

/*=============================================
Validar si existe la base de datos con la tabla admins
=============================================*/

$url = "admins";
$method = "GET";
$fields = array();

$adminTable = CurlController::request($url,$method,$fields);
//si encuentra la tabla admins en la bd retornará 200
if(!$adminTable || $adminTable->status == 404){

	$admin = null;

}else{

	$admin = $adminTable->results[0] ?? null;
	//echo '<pre>'; print_r($admin); echo '</pre>';
	/*<pre> mostrar fragmentos de código en una página web sin perder el formato.*/}




?>

<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="csrf-token" content="<?php echo htmlspecialchars(CsrfController::token(), ENT_QUOTES, 'UTF-8'); ?>">
	<link rel="icon" type="image/svg+xml" href="/views/assets/img/favicon.svg">

	<!--=============================================
	Validamos si admin existe
	===============================================-->

	<?php if (!empty($admin)): ?>

		<!--=============================================
		Título del Dashboard
		===============================================-->

		<title><?php echo pos_html($admin->title_admin) ?></title>

		<!--=============================================
		Típografía del dashboard
		===============================================-->

		<?php if ($admin->font_admin != null): ?>

			<?php echo $admin->font_admin ?>

		<?php endif ?>

		<!--=============================================
		Estilos propios del dashboard
		===============================================-->

		<style>
			
			/*=============================================
			Típografía del dashboard
			=============================================*/

			<?php if ($admin->font_admin != null):?>

				body{
					font-family: <?php echo pos_css_value(str_replace("+"," ",explode("=",explode(":",explode("?",$admin->font_admin)[1])[0])[1])) ?>, sans-serif !important;	
				}

			<?php endif ?>

			/*=============================================
			Color del dashboard
			=============================================*/

			.backColor{
				background: <?php echo pos_css_value($admin->color_admin) ?> !important;
				color: #FFF !important;
				border: 0 !important;
			}

			.form-check-input:checked{
				background-color: <?php echo pos_css_value($admin->color_admin) ?> !important;
			    border-color: <?php echo pos_css_value($admin->color_admin) ?> !important;
			}

			.textColor{
				color: <?php echo pos_css_value($admin->color_admin) ?> !important;
			}

			.page-item.active .page-link {
				z-index: 3;
				color: #fff !important;
				background-color: <?php echo pos_css_value($admin->color_admin) ?> !important;
				border-color: <?php echo pos_css_value($admin->color_admin) ?> !important;
			}

			.page-link {
				color: <?php echo pos_css_value($admin->color_admin) ?> !important;		
			}

		</style>

	<?php else: ?>

		<title>CMS Builder</title>

	<?php endif ?>

	<!--=============================================
	CUSTOM JS SERVER
	===============================================-->

	<script src="/views/assets/js/alerts/alerts.js"></script>

	<!--=============================================
	PLUGINS CSS
	===============================================-->

	<!-- https://www.w3schools.com/bootstrap5/ -->
	<link rel="stylesheet" href="/views/assets/plugins/bootstrap5/bootstrap.min.css" >
	<!-- https://fontawesome.com/v5/search -->
	<link rel="stylesheet" href="/views/assets/plugins/fontawesome-free/css/all.min.css">
	<!-- https://icons.getbootstrap.com/ -->
	<link rel="stylesheet" href="/views/assets/plugins/bootstrap-icon/bootstrap-icons.min.css">
	<!-- https://www.jqueryscript.net/demo/Google-Inbox-Style-Linear-Preloader-Plugin-with-jQuery-CSS3/#google_vignette -->
	<link rel="stylesheet" href="/views/assets/plugins/material-preloader/material-preloader.css">
	<!-- https://codeseven.github.io/toastr/demo.html -->
	<link rel="stylesheet" href="/views/assets/plugins/toastr/toastr.min.css">
	<!--  https://www.daterangepicker.com/ -->
	<link rel="stylesheet" href="/views/assets/plugins/daterangepicker/daterangepicker.css">
	<!-- https://bootstrap-tagsinput.github.io/bootstrap-tagsinput/examples/ -->
	<link rel="stylesheet" href="/views/assets/plugins/tags-input/tags-input.css">
	<!-- https://select2.org/ -->
	<link rel="stylesheet" href="/views/assets/plugins/select2/select2.min.css">
    <link rel="stylesheet" href="/views/assets/plugins/select2/select2-bootstrap4.min.css">
    <!-- https://xdsoft.net/jqplugins/datetimepicker/ -->
    <link rel="stylesheet" href="/views/assets/plugins/datetimepicker/datetimepicker.min.css">
    <!-- https://summernote.org -->	
    <link rel="stylesheet" href="/views/assets/plugins/summernote/summernote-bs4.min.css"> 
    <link rel="stylesheet" href="/views/assets/plugins/summernote/summernote.min.css">
    <link rel="stylesheet" href="/views/assets/plugins/summernote/emoji.css">
    <!-- https://codemirror.net/ -->
    <link rel="stylesheet" href="/views/assets/plugins/codemirror/codemirror.css">
	<link rel="stylesheet" href="/views/assets/plugins/codemirror/monokai.css">
	<!-- https://www.jqueryscript.net/slider/Carousel-Slideshow-jdSlider.html -->
	<link rel="stylesheet" href="/views/assets/plugins/jdSlider/jdSlider.css"> <!-- plugin para tener scroll tipo carrusel	-->


	<!--=============================================
	PLUGINS JS
	===============================================-->

	<!-- https://jquery.com/ -->
	<script src="/views/assets/plugins/jquery/jquery.min.js"></script>
	<!-- CSRF: every jQuery AJAX call sends the session token; cms/ajax/* rejects mutating requests without it -->
	<script>
		$.ajaxSetup({ headers: { "X-CSRF-Token": $('meta[name="csrf-token"]').attr("content") } });
	</script>
	<!-- https://jqueryui.com/ -->
	<script src="/views/assets/plugins/jquery-ui/jquery-ui.min.js"></script>
	<!-- https://www.w3schools.com/bootstrap5/ -->
	<script src="/views/assets/plugins/bootstrap5/bootstrap.bundle.min.js"></script>
	<!-- https://sweetalert2.github.io/ -->
	<script src="/views/assets/plugins/sweetalert/sweetalert.min.js"></script> 
	<!-- https://www.jqueryscript.net/demo/Google-Inbox-Style-Linear-Preloader-Plugin-with-jQuery-CSS3/ -->
	<script src="/views/assets/plugins/material-preloader/material-preloader.js"></script> 
	<!-- https://codeseven.github.io/toastr/demo.html -->
	<script src="/views/assets/plugins/toastr/toastr.min.js"></script>
	<!-- http://josecebe.github.io/twbs-pagination/ -->
	<script src="/views/assets/plugins/twbs-pagination/twbs-pagination.min.js"></script> 
	<!-- https://momentjs.com/ -->
	<script src="/views/assets/plugins/moment/moment.min.js"></script>
	<script src="/views/assets/plugins/moment/moment-with-locales.min.js"></script>
	<!--  https://www.daterangepicker.com/ -->
	<script src="/views/assets/plugins/daterangepicker/daterangepicker.js"></script>	
	<!-- https://bootstrap-tagsinput.github.io/bootstrap-tagsinput/examples/ -->
	<script src="/views/assets/plugins/tags-input/tags-input.js"></script> 
	<!-- https://select2.org/ -->
	<script src="/views/assets/plugins/select2/select2.full.min.js"></script>
	<!-- https://xdsoft.net/jqplugins/datetimepicker/ -->
	<script src="/views/assets/plugins/datetimepicker/datetimepicker.full.min.js"></script>
	<!-- https://summernote.org -->	
	<script src="/views/assets/plugins/summernote/summernote.min.js"></script>
	<script src="/views/assets/plugins/summernote/summernote-bs4.js"></script>
    <script src="/views/assets/plugins/summernote/summernote-code-beautify-plugin.js"></script>
	<script src="/views/assets/plugins/summernote/emoji.config.js"></script>
	<script src="/views/assets/plugins/summernote/tam-emoji.min.js"></script>
	<!-- https://codemirror.net/ -->
	<script src="/views/assets/plugins/codemirror/codemirror.js"></script>
	<script src="/views/assets/plugins/codemirror/xml.js"></script>
	<script src="/views/assets/plugins/codemirror/formatting.js"></script>
	<!-- https://www.chartjs.org/ -->
	<script src="/views/assets/plugins/chartjs/chartjs.min.js"></script>
	<!-- https://www.jqueryscript.net/slider/Carousel-Slideshow-jdSlider.html -->
	<script src="/views/assets/plugins/jdSlider/jdSlider.js"></script>

	<!--=============================================
	CUSTOM CSS
	===============================================-->
	<link rel="stylesheet" href="/views/assets/css/custom/custom.css">
	<link rel="stylesheet" href="/views/assets/css/dashboard/dashboard.css">
	<link rel="stylesheet" href="/views/assets/css/colors/colors.css">
	<link rel="stylesheet" href="/views/assets/css/fms/fms.css">


</head>
<body>

	<?php if (!$trustedRequest): ?>

		<div class="alert alert-danger m-3 rounded" role="alert">
			Tu sesión expiró o la solicitud no es válida. No se guardó ningún cambio.
			<a href="/" class="alert-link">Vuelve al inicio</a> e intenta de nuevo.
		</div>

</body>
</html>

	<?php return; endif ?>

	<?php 

	if(!isset($_SESSION["admin"])){

		if($admin == null){
			//no existe la tabla admin por ello se manda a instalar el cms 
			include "pages/install/install.php";

		}else{
			//si existe la tabla admin pero no se encuentra loge por ello se dedirige a login
			include "pages/login/login.php";
		}

	}

	?>

	<?php if (isset($_SESSION["admin"])): ?>

		<!--=============================================
		PLANTILLA DASHBOARD
		===============================================-->

		<div class="d-flex backDashboard" id="wrapper">
			
			<!--=============================================
			SIDEBAR
			===============================================-->

			<?php include "modules/sidebar.php" ?>

			<div id="page-content-wrapper">
				
				<!--=============================================
				NAV
				===============================================-->

				<?php include "modules/nav.php" ?>

				<!--=============================================
				ALERT: electronic invoices stuck before the SRI (superadmin/admin)
				===============================================-->

				<?php require_once "controllers/invoicealert.controller.php"; echo InvoiceAlert::render($_SESSION["admin"]); ?>

				<!--=============================================
				ALERT: SRI unreachable (every role, filled by connectivity.js)
				===============================================-->

				<div id="sriConnectivity"></div>

				<!--=============================================
				MAIN PAGE
				===============================================-->

				<?php if (!empty($routesArray[0])): ?>

					<?php if ($routesArray[0] == "logout" || $routesArray[0] == "reports" ): ?>

						<?php include "pages/".$routesArray[0]."/".$routesArray[0].".php"; ?>

					<?php else: ?>

						<!--=========================================
						Validar permisos
						===========================================-->

						<?php if ($_SESSION["admin"]->rol_admin == "superadmin" || $_SESSION["admin"]->rol_admin == "admin" || $_SESSION["admin"]->rol_admin == "editor" && isset(json_decode(urldecode($_SESSION["admin"]->permissions_admin), true)[$routesArray[0]]) && json_decode(urldecode($_SESSION["admin"]->permissions_admin), true)[$routesArray[0]] == "on"): ?>

							<!--=========================================
							Agregamos páginas dinámicas y personalizadas
							===========================================-->

							<?php 

								$url = "pages?linkTo=url_page&equalTo=".ApiUrl::value(rawurldecode($routesArray[0]));
								$method = "GET";
								$fields = array();

								$page = CurlController::request($url,$method,$fields);
								
								if($page->status == 200 && $page->results[0]->type_page == "modules"){

									include "pages/dynamic/dynamic.php";
								
								}else if($page->status == 200 && $page->results[0]->type_page == "custom"){

									include "pages/custom/".$routesArray[0]."/".$routesArray[0].".php";
								
								}else{

									include "pages/404/404.php";
								
								}

							?>

						<?php else: ?>

							<?php include "pages/404/404.php"; ?>

						<?php endif ?>
						
					<?php endif ?>

				<?php else: ?>


					<!--=========================================
				 	Validar permisos para super y admins
					===========================================-->

					<?php if ($_SESSION["admin"]->rol_admin == "superadmin" || $_SESSION["admin"]->rol_admin == "admin"): ?>

						<!--=========================================
						Agregamos la página inicial
						===========================================-->

						<?php 

							$url = "pages?linkTo=order_page&equalTo=1";
							$method = "GET";
							$fields = array();

							$page = CurlController::request($url,$method,$fields);

							if($page->status == 200 && $page->results[0]->type_page == "modules"){

								include "pages/dynamic/dynamic.php";
							
							}else if($page->status == 200 && $page->results[0]->type_page == "custom"){

								include "pages/custom/".$page->results[0]->url_page."/".$page->results[0]->url_page.".php";
							
							}else{

								include "pages/404/404.php";
							
							}
						
						?>

					<?php else: ?>

					<!--=========================================
				 	Validar permisos para editores
					===========================================-->

						<?php if ($_SESSION["admin"]->rol_admin == "editor"): ?>

							<?php

								$url = "pages?linkTo=url_page&equalTo=".array_keys(json_decode(urldecode($_SESSION["admin"]->permissions_admin),true))[0];
								$method = "GET";
								$fields = array();

								$page = CurlController::request($url,$method,$fields);

								$routesArray[0] = array_keys(json_decode(urldecode($_SESSION["admin"]->permissions_admin),true))[0];

								if($page->status == 200 && $page->results[0]->type_page == "modules"){

									include "pages/dynamic/dynamic.php";
								
								}else if($page->status == 200 && $page->results[0]->type_page == "custom"){

									include "pages/custom/".$page->results[0]->url_page."/".$page->results[0]->url_page.".php";
								
								}else{

									include "pages/404/404.php";
								
								}

							?>

						<?php endif ?>

					<?php endif ?>

				<?php endif ?>

			</div>

		</div>

		<?php 

		/*=============================================
    	Incluimos modal de perfiles
    	=============================================*/

    	include "modules/modals/profile.php"; 
		require_once "controllers/admins.controller.php";
		$update = new AdminsController();
	    $update->updateAdmin();

	    if($_SESSION["admin"]->rol_admin == "superadmin"){

	    	/*=============================================
	    	Incluimos modal de páginas
	    	=============================================*/

		    include "views/modules/modals/pages.php";

		    require_once "controllers/pages.controller.php";
			$managePage = new PagesController();
		    $managePage->managePage();

		    /*=============================================
	    	Incluimos modal de módulos
	    	=============================================*/

		    include "views/modules/modals/modules.php";

		    require_once "controllers/modules.controller.php";
			$manageModule = new ModulesController();
			$manageModule->manageModule();
   
		}

		?>

	<!--=============================================
	CUSTOM JS
	===============================================-->

	<script src="/views/assets/js/dashboard/dashboard.js"></script>
	<script src="/views/assets/js/pages/pages.js"></script>
	<script src="/views/assets/js/modules/modules.js"></script>
	<script src="/views/assets/js/dynamic-forms/dynamic-forms.js"></script>
	<script src="/views/assets/js/dynamic-tables/dynamic-tables.js"></script>
	<script src="/views/assets/js/fms/fms.js"></script>
	<script src="/views/assets/js/purchase/purchase.js"></script>
	<script src="/views/assets/js/stock/stock.js"></script>
	<script src="/views/assets/js/creditnotes/creditnotes.js"></script>
	<script src="/views/assets/js/mailsettings/mailsettings.js"></script>
		
	<?php endif ?>

	<script src="/views/assets/js/forms/forms.js"></script>
	<script src="/views/assets/js/connectivity/connectivity.js"></script>
	
	
</body>
</html>