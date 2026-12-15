<?php 

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Only a logged-in admin may use this endpoint
=============================================*/

AjaxGuard::enforce(AjaxGuard::page("pos"));

require_once "../controllers/curl.controller.php";
require_once "../controllers/creditstock.controller.php";

class StockAjax{

	public $id_office_admin;
	public $token_admin;

	public function updateStock(){

	    /*=============================================
	    Traer los productos de la sucursal
	    =============================================*/
	    $url = "products?linkTo=id_office_product&equalTo=".ApiUrl::int($this->id_office_admin)."&select=id_product";
	    $productsStock = CurlController::request($url,"GET",array());

    	if($productsStock->status != 200){
    		return;
    	}

    	$failed = false;

    	foreach ($productsStock->results as $value) {

    		/*=============================================
    		Compras menos ventas más lo devuelto con notas de crédito
    		(las rechazadas por el SRI no cuentan). Se lee y se escribe bajo
    		el candado del producto para no pisar una devolución concurrente.
    		=============================================*/
    		$lock = OrderLock::acquireNamed("stock-".(int)$value->id_product, 10.0);

    		if($lock === null){
    			$failed = true;
    			continue;
    		}

    		$stock = CreditStock::compute($value->id_product);

    		/*=============================================
    		Si alguna lectura falló, no se sobrescribe el stock con un
    		historial incompleto
    		=============================================*/
    		if($stock === null){
    			$failed = true;
    			OrderLock::release($lock);
    			continue;
    		}

    		$url = "products?id=".$value->id_product."&nameId=id_product&token=".$this->token_admin."&table=admins&suffix=admin";
    		$updateStock = CurlController::request($url,"PUT",http_build_query(array("stock_product" => $stock)));

    		OrderLock::release($lock);

    		if($updateStock->status != 200){
    			$failed = true;
    		}
    	}

    	if(!$failed){
    		echo 200;
    	}

	}

}

if(isset($_POST["id_office_admin"])){

	$ajax = new StockAjax();
	$ajax -> id_office_admin = $_POST["id_office_admin"];
	$ajax -> token_admin = AjaxGuard::token();
	$ajax -> updateStock();
}