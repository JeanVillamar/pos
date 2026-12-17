<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Only a logged-in admin may use this endpoint
=============================================*/

AjaxGuard::enforce(AjaxGuard::page("pos"));

require_once "../controllers/curl.controller.php";
require_once "../controllers/template.controller.php";
require_once "../controllers/pos.helper.php";
require_once "../controllers/ordertotals.controller.php";
require_once "../controllers/orderlock.controller.php";
require_once "../controllers/checkoutguard.controller.php";
require_once "../controllers/stockguard.controller.php";
require_once "../controllers/saledeletion.controller.php";
date_default_timezone_set('America/Guayaquil'); //importante zona horaria para Guayaquil por las cajas diarias

class PosController{

	/*=============================================
	Función para cargar productos
	=============================================*/

	public $limit;
	public $startAt;
	public $category;
	public $search;
	public $idOffice;	

	public function loadProducts(){

		if($this->category == "all"){

			if($this->search == ""){

				$url = "relations?rel=products,categories&type=product,category&linkTo=id_office_product,status_product&equalTo=".ApiUrl::intCsv($this->idOffice).",1&orderBy=id_product&orderMode=DESC&startAt=".ApiUrl::int($this->startAt)."&endAt=".ApiUrl::int($this->limit);
				$method = "GET";
				$fields = array();

				$products = CurlController::request($url,$method,$fields);

				if($products->status == 200){

					$products = $products->results;	

					/*=============================================
					Traer Total de productos
					=============================================*/

					$url = "relations?rel=products,categories&type=product,category&linkTo=id_office_product,status_product&equalTo=".ApiUrl::intCsv($this->idOffice).",1";

					$totalPageProducts = ceil(ApiClient::total($url)/$this->limit);

				}else{

					$products = array();
					$totalPageProducts = 0;
				}

			}else{

				/*=============================================
				Columnas de búsqueda
				=============================================*/

				$linkTo = ["code_product", "sku_product", "title_product"];

				/*=============================================
				Itineración de búsqueda
				=============================================*/

				foreach ($linkTo as $key => $value) {
					
					$url = "relations?rel=products,categories&type=product,category&linkTo=".ApiUrl::name($value).",id_office_product,status_product&search=".ApiUrl::term($this->search).",".ApiUrl::intCsv($this->idOffice).",1&orderBy=id_product&orderMode=DESC&startAt=".ApiUrl::int($this->startAt)."&endAt=".ApiUrl::int($this->limit);

					$method = "GET";
					$fields = array();

					$products = CurlController::request($url,$method,$fields);

					if($products->status == 200){

						$products = $products->results;

						/*=============================================
						Traer Total de productos
						=============================================*/

						$url = "relations?rel=products,categories&type=product,category&linkTo=".ApiUrl::name($value).",id_office_product,status_product&search=".ApiUrl::term($this->search).",".ApiUrl::intCsv($this->idOffice).",1";

						$totalPageProducts = ceil(ApiClient::total($url)/$this->limit);
					
						break;
					
					}else{

						$products = array();
						$totalPageProducts = 0;

					}
				}

			}

		}else{

			$url = "relations?rel=products,categories&type=product,category&linkTo=id_office_product,status_product,id_category_product&equalTo=".ApiUrl::intCsv($this->idOffice).",1,".ApiUrl::int($this->category)."&orderBy=id_product&orderMode=DESC&startAt=".ApiUrl::int($this->startAt)."&endAt=".ApiUrl::int($this->limit);
			$method = "GET";
			$fields = array();

			$products = CurlController::request($url,$method,$fields);

			if($products->status == 200){

				$products = $products->results;	

				/*=============================================
				Traer Total de productos
				=============================================*/

				$url = "relations?rel=products,categories&type=product,category&linkTo=id_office_product,status_product,id_category_product&equalTo=".ApiUrl::intCsv($this->idOffice).",1,".ApiUrl::int($this->category);

				$totalPageProducts = ceil(ApiClient::total($url)/$this->limit);

			}else{

				$products = array();
				$totalPageProducts = 0;
			}

		}

		$htmlProducts = "";

		if (!empty($products)){
		
			foreach ($products as $key => $value){

				$htmlProducts .= '<div class="col-12 col-lg-6 col-xl-4 p-2 btn addProductPos" idProduct = "'.$value->id_product.'">
					
					<div class="card rounded border-0 position-relative">';

						if ($value->discount_product > 0){

							$htmlProducts .= '<div class="position-absolute small bg-red p-1 shadow-sm rounded" style="top:4px; left:4px; font-size:10px">'.$value->discount_product.'% OFF</div>';
							
						}
						
						$htmlProducts .= '<div class="position-absolute small bg-white p-1 shadow-sm rounded" style="top:4px; right:4px; font-size:10px">'.pos_html($value->sku_product).'</div>

						<img src="'.pos_url(urldecode($value->img_product)).'" class="card-img-top px-5 py-3 mx-auto" style="width:200px !important">

						<div class="card-body">
							
							<h6 class="font-weight-bold text-gray samll">'.pos_html(urldecode($value->title_category)).'</h6>
							<h6 class="card-title pb-2 font-weight-bold">'.pos_html(urldecode($value->title_product)).'</h6>

							<div class="d-flex justify-content-between">';

								if($value->stock_product < 50){

									$colorStock = "bg-maroon";
								}

								if($value->stock_product >= 50 && $value->stock_product < 100){

									$colorStock = "bg-indigo";
								}

								if($value->stock_product >= 100){

									$colorStock = "bg-teal";
								}

								$htmlProducts .= '<div class="card-text small h6 badge badge-default pb-0 '.$colorStock .'" style="font-size:10px; padding-top:6px">
									
									'.$value->stock_product.'

								</div>';

								$url = OrderTotals::pricingUrl($value->id_product); // latest purchase, same rule as checkout

								$price = CurlController::request($url,$method,$fields);

								if($price->status == 200){

									$price = $price->results[0]->price_purchase;

									if($value->discount_product > 0){

										$discount = $price-($price*($value->discount_product/100));
									}

								}else{

									$price = 0;
								}

								if ($value->discount_product > 0){

									$htmlProducts .= '<span class="small ms-auto pe-1 h6 mt-1 text-red font-weight-bold" style="font-size:12px"><s>$ '.number_format($price,2).'</s></span>


									<div class="small h6 mt-1 textColor font-weight-bold"><strong>$ '.number_format($discount,2).'</strong></div>';

								}else{

									$htmlProducts .= '<div class="small h6 mt-1 textColor font-weight-bold"><strong>$ '.number_format($price,2).'</strong></div>';

								}

							$htmlProducts .= '</div>

						</div>

					</div>
				</div>';
				
			}

		}

		$response = array(
			"htmlProducts" => $htmlProducts,
			"totalPagesProducts" => $totalPageProducts
		);

		echo json_encode($response);


	}	

		/*=============================================
	Crear nueva orden
	=============================================*/	

	public $token;
	public $seller;

	public function newOrder(){

		/*=============================================
		Validar primero que exista caja del día abierta
		=============================================*/

		$url = "cashs?linkTo=date_created_cash,status_cash,id_office_cash&equalTo=".date("Y-m-d").",1,".ApiUrl::intCsv($this->idOffice)."&select=status_cash";
		$method = "GET";
		$fields = array();

		$cash = CurlController::request($url,$method,$fields);
		
		if($cash->status == 404){

			echo "current cash error";
			return;
		
		}else{

			/*=============================================
			Validar que la caja del día anterior haya sido cerrada
			=============================================*/

			$yesterday = date("Y-m-d", strtotime(date("Y-m-d")."- 1 days"));
			
			$url = "cashs?linkTo=date_created_cash,status_cash,id_office_cash&equalTo=".$yesterday.",1,".ApiUrl::intCsv($this->idOffice)."&select=status_cash"; 
			$method = "GET";
			$fields = array();

			$cash = CurlController::request($url,$method,$fields);

			if($cash->status == 200){

				echo "yesterday cash error";
				return;

			}

		}

		/*=============================================
		Crear número de transacción
		=============================================*/

		$transaction_order = TemplateController::genNumCode(12);

		/*=============================================
		No repetir Número de transacción en BD
		=============================================*/

		$validate = TemplateController::transValidate($transaction_order);

		if($validate){

			/*=============================================
			Crear nueva orden
			=============================================*/

			$url = "orders?&token=".$this->token."&table=admins&suffix=admin";
			$method = "POST";
			$fields = array(
				"transaction_order" => $transaction_order,
				"id_admin_order" => $this->seller,
				"id_office_order" => $this->idOffice,
				"status_order" => "Pendiente",
				"date_created_order" => date("Y-m-d")
			);

			$createOrder = CurlController::request($url,$method,$fields);

			if($createOrder->status == 200){

				$response = array(
					"type" => "new",
					"id_order" => $createOrder->results->lastId,
					"transaction_order" => $transaction_order
				);

				echo json_encode($response);

			}else{

				echo "logout";
			}


		}else{

			/*=============================================
			Repetir proceso en caso que el número de la transacion exista
			=============================================*/

			$ajax = new PosController();
			$ajax -> token = $this->token;
			$ajax -> seller = $this->seller;
			$ajax -> idOffice = $this->idOffice;
			$ajax -> newOrder();
			

		}
	}

	/*=============================================
	Actualizar orden
	=============================================*/	

	public $idOrder;
	public $idClient;
	// Read under the order lock: only a Pendiente order accepts edits
	private function orderIsEditable($idOrder){

		$order = CurlController::request("orders?linkTo=id_order&equalTo=".urlencode((string)$idOrder)."&select=id_order,status_order","GET",array());

		return $order->status == 200 && CheckoutGuard::isEditable($order->results[0]->status_order ?? null);
	}

	public function updateOrder(){

		// Money is never taken from the browser: totals are rebuilt from the order lines
		// and the products' authoritative price/discount/tax (see OrderTotals).
		// Same per-order lock as payment: a concurrent quantity change or checkout must not
		// interleave with this recompute
		$lock = OrderLock::acquire($this->idOrder);

		if($lock === null){

			echo "locked";
			return;
		}

		try{

			// A settled order is never repriced or re-assigned (its signed XML would no longer match)
			if(!$this->orderIsEditable($this->idOrder)){

				echo "completed";
				return;
			}

			$totals = OrderTotals::recompute($this->idOrder, $this->token, array(
				"id_client_order" => $this->idClient
			));

		}finally{

			OrderLock::release($lock);
		}

		if($totals !== null){

			echo "ok";
		
		}else{

			echo "logout";
		}	

	}

	/*=============================================
	Agregar nuevo cliente
	=============================================*/	

	public $name_client;
	public $surname_client;
	public $dni_client;
	public $email_client;
	public $phone_client;
	public $address_client;
	
	public function newClient(){

		$url = "clients?token=".$this->token."&table=admins&suffix=admin";
		$method = "POST";
		$fields = array(
			"name_client" => $this->name_client,
			"surname_client" => $this->surname_client,
			"dni_client" => $this->dni_client,
			"email_client" => $this->email_client,
			"phone_client" => $this->phone_client,
			"address_client" => $this->address_client,
			"id_office_client" => $this->idOffice,
			"date_created_client" => date("Y-m-d")
		);

		$addClient = CurlController::request($url,$method,$fields);

		if($addClient->status == 200){

			echo $addClient->results->lastId;
		
		}else{

			echo "logout";
		}


	}

	/*=============================================
	Agregar producto a la lista de órdenes
	=============================================*/

	public $idProduct;

	public function addProductPos(){

		$idOrder = pos_valid_id($this->idOrder);

		if($idOrder === null){

			echo "error order";
			return;

		}

		// Same per-order lock as checkout and updateOrder: a line cannot be added between
		// checkout's recompute and its reload, nor to an order completed meanwhile
		$lock = OrderLock::acquire($idOrder);

		if($lock === null){

			echo "locked";
			return;
		}

		$stockLock = StockGuard::lock($this->idProduct);

		if($stockLock === null){

			OrderLock::release($lock);
			echo "locked";
			return;
		}

		try{

			$this->addProductPosLocked($idOrder);

		}finally{

			OrderLock::release($stockLock);
			OrderLock::release($lock);
		}
	}

	private function addProductPosLocked($idOrder){

		/*=============================================
		The order must exist, be Pendiente and belong to the posted office
		before any sale is created (an empty/foreign id used to reach the API
		and end in a database error). Read under the order lock.
		=============================================*/

		$getOrder = CurlController::request("orders?linkTo=id_order&equalTo=".ApiUrl::int($idOrder)."&select=id_order,status_order,id_office_order","GET",array());

		if($getOrder->status != 200 || !pos_order_accepts_sales($getOrder->results[0], $this->idOffice)){

			echo "error order";
			return;

		}

		$this->idOrder = $idOrder;

		$url = OrderTotals::pricingUrl($this->idProduct);
		$method = "GET";
		$fields = array();

		$getProduct = CurlController::request($url,$method,$fields);

		if($getProduct->status == 200){

			$product = $getProduct->results[0];

			$shortage = StockGuard::shortage($product->title_product, CreditStock::compute($this->idProduct), 1);

			if($shortage !== null){

				echo "stock|".pos_html($shortage);

				return;
			
			}else{

				/*=============================================
				Validar que el producto no exista en esa orden
				=============================================*/

				$url = "sales?linkTo=id_order_sale,id_product_sale&equalTo=".ApiUrl::int($this->idOrder).",".ApiUrl::int($this->idProduct)."&select=id_sale";
				$method = "GET";
				$fields = array();

				$getSale = CurlController::request($url,$method,$fields);

				if($getSale->status == 200){

					echo "product exist";
					return;
				}

				/*=============================================
				Subir a ventas
				=============================================*/
				// Unit price after discount (shown in the row); the stored line subtotal
				// follows the same contract as the quantity-change path (see pos_discounted_subtotal).
				$price_purchase = pos_discounted_subtotal($product->price_purchase, 1, $product->discount_product);
				$saleTax = pos_sale_tax_fields($product->tax_product);

				$url = "sales?token=".$this->token."&table=admins&suffix=admin";
				$method = "POST";
				$fields = array(
					"id_order_sale" => $this->idOrder,
					"id_product_sale" => $this->idProduct,
					"tax_type_sale" => $saleTax[0],
					"tax_sale" => $saleTax[1],
					"discount_sale" => $product->discount_product,
					"qty_sale" => 1,
					"subtotal_sale" => $price_purchase, // discounted line subtotal, same meaning as in the quantity-change path
					"status_sale" => "Pendiente",
					"id_admin_sale" => $this->seller,
					"id_client_sale" => $this->idClient,
					"id_office_sale" => $this->idOffice,
					"date_created_sale" => date("Y-m-d")
				);

				$createSale = CurlController::request($url,$method,$fields);
				
				if($createSale->status == 200){

					/*=============================================
					Devolver HTML
					=============================================*/

					$html = '<tr>
				
								<td>
									<div>
										<img src="'.pos_url(urldecode($product->img_product)).'" class="me-auto rounded mt-2 float-start"style="width:60px !important; height:60px !important">

										<div class="ms-2 float-start">
											
											<span class="badge badge-default backColor rounded" style="font-size:10px">'.pos_html(urldecode($product->sku_product)).'</span>';

											if($product->discount_product > 0){

												$html .= '<span class="badge badge-default bg-red rounded ms-1" style="font-size:10px">'.$product->discount_product.'%</span>

												<h6 class="font-weight-bold  mb-0 text-muted"><strong>'.pos_html(urldecode($product->title_product)).'</strong></h6>
												<small>$ '.number_format($price_purchase,2).' <span class="ms-1 text-red" style="font-size:12px"><s>$ '.number_format($product->price_purchase,2).' </s></span></small>';

											}else{
												$html .= '<h6 class="font-weight-bold  mb-0 text-muted"><strong>'.pos_html(urldecode($product->title_product)).'</strong></h6>
												<small>$  '.number_format($price_purchase,2). '</small>
												<INPUT type="text"
												name="precios[' . pos_html($product->sku_product) . ']"
												value="' . number_format($price_purchase, 2, '.', '') . '"
												class="form-control form-control-sm modifyPriceProduct"
												key="' . $product->id_product . '"
												style="width: 100px;" />';												
											}

										$html .= '</div>
									</div>
								</td>

								<td class="text-center">

									<div class="d-flex justify-content-center">
										
										<div class="input-group mb-3 mt-2" style="width:130px"> 
											 
											<span class="input-group-text rounded-start bg-light btnQty" type="btnMin" style="cursor:pointer" key="'.$product->id_product.'">
												<i class="bi bi-dash-lg"></i>
											</span>

											<input type="number" class="form-control text-center showQuantity showQuantity_'.$product->id_product.'" value="1" key="'.$product->id_product.'" style="font-size:12px">

											<span class="input-group-text rounded-end bg-light btnQty" type="btnMax" style="cursor:pointer" key="'.$product->id_product.'">
												<i class="bi bi-plus-lg"></i>
											</span>

										</div>
									</div>
									
								</td>

								<td>
								
									<h6 class="text-center my-3 pricePurchase pricePurchase_'.$product->id_product.'" pricePurchase="'.$price_purchase.'" originalPricePurchase="'.$product->price_purchase.'">$ '.number_format($price_purchase,2).'</h6>
								</td>

								<td class="text-center">
									<button type="button" class="btn btn-sm rounded ms-1 mt-2 py-2 px-3 bg-red deleteSale deleteSale_'.$product->id_product.'" idSale="'.$createSale->results->lastId.'" taxSale="'.$saleTax[1].'" discountSale="'.$product->discount_product.'">
										<i class="bi bi-trash"></i>
									</button>
								</td>
							</tr>';

						echo $html;


				}else if($createSale->status == 500){

					// Controlled API failure (not an expired token): do not log the user out
					echo "error server";

				}else{

					echo "logout";
				}

			}

		}

	}

	/*=============================================
	Actualizar Cantidad
	=============================================*/

	public $idSaleUpdate;
	public $qtySale;

	public function updateSale(){

		// Only the quantity comes from the browser; it must be a positive whole number
		$qty = pos_valid_qty($this->qtySale);

		if($qty === null){

			echo "error qty";
			return;
		}

		$getSale = CurlController::request("sales?linkTo=id_sale&equalTo=".urlencode((string)$this->idSaleUpdate)."&select=id_sale,id_order_sale,id_product_sale,qty_sale","GET",array());

		if($getSale->status != 200){

			echo "logout";
			return;
		}

		// The quantity write, the recompute and a rollback form one critical section
		// per order (the same lock payment holds)
		$lock = OrderLock::acquire($getSale->results[0]->id_order_sale);

		if($lock === null){

			echo "locked";
			return;
		}

		$idProduct = $getSale->results[0]->id_product_sale;
		$stockLock = StockGuard::lock($idProduct);

		if($stockLock === null){

			OrderLock::release($lock);
			echo "locked";
			return;
		}

		try{

			$this->updateSaleLocked($getSale->results[0]->id_order_sale, $idProduct, $qty);

		}finally{

			OrderLock::release($stockLock);
			OrderLock::release($lock);
		}
	}

	private function updateSaleLocked($idOrderSale, $idProduct, $qty){

		// The rollback value is read under the lock, so it is never a stale quantity
		$fresh = CurlController::request("sales?linkTo=id_sale&equalTo=".urlencode((string)$this->idSaleUpdate)."&select=qty_sale","GET",array());

		if($fresh->status != 200){

			echo "logout";
			return;
		}

		$previousQty = (int)$fresh->results[0]->qty_sale;

		if(!$this->orderIsEditable($idOrderSale)){

			echo "completed";
			return;
		}

		if($qty > $previousQty){

			$shortage = StockGuard::shortageOfLine(StockGuard::productName($idProduct), CreditStock::compute($idProduct), $previousQty, $qty);

			if($shortage !== null){

				echo "stock|".pos_html($shortage)."|".$previousQty;
				return;
			}
		}

		$url = "sales?id=".ApiUrl::int($this->idSaleUpdate)."&nameId=id_sale&token=".$this->token."&table=admins&suffix=admin";
		$method = "PUT";
		$fields = http_build_query(array("qty_sale" => $qty));

		$updateSale = CurlController::request($url,$method,$fields);

		if($updateSale->status != 200){

			echo "logout";
			return;
		}

		// The line subtotal and the order totals are recomputed server-side
		$totals = OrderTotals::recompute($idOrderSale, $this->token);

		if($totals === null){

			// The quantity is already stored but the subtotal could not be rebuilt:
			// put the previous quantity back so quantity and subtotal stay consistent
			CurlController::request($url,$method,http_build_query(array("qty_sale" => $previousQty)));

			// A partial recompute may have stored subtotals for the new quantity: realign them
			OrderTotals::recompute($idOrderSale, $this->token);

			echo "error totals";
			return;
		}

		echo "ok";

	}

	/*=============================================
	Remover Venta
	=============================================*/

	public $idSaleDelete;

 /**
  * Deletes a sale from the system if it is not finalized.
  *
  * This function checks if the sale is completed. If not, it proceeds to delete the sale.
  *
  * @return void Outputs "ok" if the sale is successfully deleted, "error" if the sale is completed, or "logout" if the deletion fails.
  */
 public function deleteSale(){

     // The sale only tells us which order it belongs to; its status is rechecked
     // inside the per-order payment lock (see SaleDeletion).
     $getSale = CurlController::request("sales?linkTo=id_sale&equalTo=".urlencode($this->idSaleDelete)."&select=id_sale,id_order_sale",
         "GET", array());

     if($getSale->status != 200){

         echo "error";

         return;
     }

     echo $this->deleteSalesLocked($getSale->results[0]->id_order_sale, array((int)$getSale->results[0]->id_sale));

 }

	/*=============================================
	Delete pending sales of one order under the payment lock
	=============================================*/

	private function deleteSalesLocked($idOrder, $onlyIds){

		$token = $this->token;

		return SaleDeletion::run(

			$idOrder,

			function($id){

				$res = CurlController::request("sales?linkTo=id_order_sale&equalTo=".ApiUrl::int($id)."&select=id_sale,status_sale", "GET", array());

				if($res->status == 200){ return $res->results; }
				if($res->status == 404){ return array(); }

				return null;
			},

			function($idSale) use ($token){

				$url = "sales?id=".$idSale."&nameId=id_sale&token=".$token."&table=admins&suffix=admin";

				return CurlController::request($url, "DELETE", array())->status == 200;
			},

			$onlyIds

		);
	}

	/*=============================================
	Remover todas las Ventas
	=============================================*/

	public $idOrderSale;

	public function deleteAllSale(){

		/*=============================================
		Only pending sales are deletable; the status is checked inside the
		per-order payment lock, so a payment in progress is never raced.
		=============================================*/

		echo $this->deleteSalesLocked($this->idOrderSale, null);
	}

	/*=============================================
	Remover Órden
	=============================================*/

	public $idOrderDelete;

 /**
  * Deletes an order and its associated sales if the order is not completed.
  *
  * This function first checks if the order is completed. If not, it deletes the order
  * and all associated sales. If the order is completed, it returns an error message.
  *
  * @return void Outputs "ok" if the order and sales are successfully deleted, "error" if the order is completed.
  */
 public function deleteOrder(){

     // Same lock as the payment: an order being invoiced must not disappear, its
     // invoice would lose the office that decides the email account
     $lock = OrderLock::acquire($this->idOrderDelete);

     if($lock === null){

         echo "error";
         return;
     }

     try{

         $this->deleteOrderLocked();

     }finally{

         OrderLock::release($lock);
     }
 }

 private function deleteOrderLocked(){

     $url = "orders?linkTo=id_order,status_order&equalTo=".ApiUrl::int($this->idOrderDelete).",Completada";
     $method = "GET";
     $fields = array();

     $getOrder = CurlController::request($url,$method,$fields);

     if($getOrder->status == 200){

         echo "error";

     }else{

         $url = "orders?id=".ApiUrl::int($this->idOrderDelete)."&nameId=id_order&token=".$this->token."&table=admins&suffix=admin";
         $method = "DELETE";
         $fields = array();

         $deleteOrder = CurlController::request($url,$method,$fields);

         if($deleteOrder->status == 200){

             $url = "sales?linkTo=id_order_sale&equalTo=".ApiUrl::int($this->idOrderDelete);
             $method = "GET";
             $fields = array();

             $getSales = CurlController::request($url,$method,$fields);

             if($getSales->status == 200){

                 $countDeleteSales = 0;

                 foreach ($getSales->results as $key => $value) {

                     $url = "sales?id=".$value->id_sale."&nameId=id_sale&token=".$this->token."&table=admins&suffix=admin";
                     $method = "DELETE";
                     $fields = array();

                     $deleteSale = CurlController::request($url,$method,$fields);

                     if($deleteSale->status == 200){

                         $countDeleteSales++;

                         if($countDeleteSales == count($getSales->results)){

                             echo "ok";
                         }
                     }
                 }

             }

         }

     }
 }

}



/*=============================================
Remover Órden
=============================================*/

if(isset($_POST["idOrderDelete"])){

    $ajax = new PosController();
    $ajax -> idOrderDelete = $_POST["idOrderDelete"];
    $ajax -> token = AjaxGuard::token();
    $ajax -> deleteOrder();

}
/*=============================================
Función para cargar productos
=============================================*/

if(isset($_POST["limit"])){

	$ajax = new PosController();
	$ajax -> limit = $_POST["limit"];
	$ajax -> startAt = $_POST["startAt"];
	$ajax -> category = $_POST["category"];
	$ajax -> search = $_POST["search"];
	$ajax -> idOffice = $_POST["idOffice"];
	$ajax -> loadProducts();

}

/*=============================================
Crear nueva orden
=============================================*/

if(isset($_POST["order"])){

	$ajax = new PosController();
	$ajax -> token = AjaxGuard::token();
	$ajax -> seller = $_POST["seller"];
	$ajax -> idOffice = $_POST["idOffice"];
	$ajax -> newOrder();
}

/*=============================================
Actualizar orden
=============================================*/	

if(isset($_POST["idOrderUpdate"])){

	$ajax = new PosController();
	$ajax -> token = AjaxGuard::token();
	$ajax -> idOrder = $_POST["idOrderUpdate"];
	$ajax -> idClient = $_POST["idClient"];
	$ajax -> updateOrder();
}

/*=============================================
Agregar nuevo cliente
=============================================*/	

if(isset($_POST["name_client"])){

	$ajax = new PosController();
	$ajax -> name_client = $_POST["name_client"];
	$ajax -> surname_client = $_POST["surname_client"];
	$ajax -> dni_client = $_POST["dni_client"];
	$ajax -> email_client = $_POST["email_client"];
	$ajax -> phone_client = $_POST["phone_client"];
	$ajax -> address_client = $_POST["address_client"];
	$ajax -> idOffice = $_POST["idOffice"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> newClient();
}

/*=============================================
Agregar producto a la lista de órdenes
=============================================*/

if(isset($_POST["idProduct"])){

	$ajax = new PosController();
	$ajax -> idProduct = $_POST["idProduct"];
	$ajax -> idOrder = $_POST["idOrder"];
	$ajax -> idClient = $_POST["idClient"];
	$ajax -> seller = $_POST["seller"];
	$ajax -> idOffice = $_POST["idOffice"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> addProductPos();

}


/*=============================================
Actualizar Cantidad
=============================================*/

if(isset($_POST["idSaleUpdate"])){

	$ajax = new PosController();
	$ajax -> idSaleUpdate = $_POST["idSaleUpdate"];
	$ajax -> qtySale = $_POST["qtySale"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> updateSale();

}


/*=============================================
Remover Venta
=============================================*/

if(isset($_POST["idSaleDelete"])){

	$ajax = new PosController();
	$ajax -> idSaleDelete = $_POST["idSaleDelete"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> deleteSale();

}

/*=============================================
Remover todas las Ventas
=============================================*/

if(isset($_POST["idOrderSale"])){
	$ajax = new PosController();
	$ajax -> idOrderSale = $_POST["idOrderSale"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> deleteAllSale();

}

/*=============================================
Remover Órden
=============================================*/

if(isset($_POST["idOrderDelete"])){

	$ajax = new PosController();
	$ajax -> idOrderDelete = $_POST["idOrderDelete"];
	$ajax -> token = AjaxGuard::token();
	$ajax -> deleteOrder();

}
