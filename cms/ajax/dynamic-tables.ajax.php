<?php

require_once "../controllers/ajaxguard.controller.php";

/*=============================================
Only a logged-in admin may use this endpoint
=============================================*/

AjaxGuard::enforce();

require_once "../controllers/curl.controller.php";
require_once "../controllers/template.controller.php";
require_once "../controllers/escape.helper.php";
require_once "../controllers/invoicealert.controller.php";
require_once "../controllers/creditnoteui.controller.php";

class DynamicTablesController{

	/*=============================================
    Eliminar Items
    =============================================*/

	public $idItemDelete;
    public $tableDelete;
	public $suffixDelete;
	public $token;

    public function deleteItems(){

    	$idItems = explode(",",$this->idItemDelete);
    	$countDelete = 0;

    	foreach ($idItems as $key => $value) {
    		
    		$url = ApiUrl::name($this->tableDelete)."?id=".ApiUrl::int(base64_decode($value))."&nameId=id_".ApiUrl::name($this->suffixDelete)."&token=".$this->token."&table=admins&suffix=admin";
			$method = "DELETE";
			$fields = array();

			$deleteItem = CurlController::request($url,$method,$fields);

			if($deleteItem->status == 200){

				$countDelete++;

				if($countDelete == count($idItems)){

					echo 200;

				}

			}

    	}		

	}

	/*=============================================
    Devolver tabla filtrada
    =============================================*/

    public $contentModule;
	public $orderBy;
	public $orderMode;
	public $limit;
	public $page;
	public $rolAdmin;
	public $search;
	public $between1;
	public $between2;
	public $idOffice;

	public function loadAjaxTable(){

		$module = (json_decode($this->contentModule));
		$startAt = ((int)$this->page-1)*(int)$this->limit;
		$table = array(); 
		$totalPages = 0;
		$totalData = 0;

    	/*=============================================
		Filtro por búsqueda
		=============================================*/

		if($this->search != ""){

			/*=============================================
			Columnas de búsqueda
			=============================================*/

			$linkTo = array();

			foreach ($module->columns as $key => $value) {
			
				if($value->visible_column == 1){

					if( $value->type_column == "text" ||
						$value->type_column == "textarea" ||
						$value->type_column == "int" ||
						$value->type_column == "double" ||
						$value->type_column == "money" ||  
						$value->type_column == "color" || 
						$value->type_column == "link" ||
						$value->type_column == "select" ||
						$value->type_column == "array" || 
						$value->type_column == "date" ||
						$value->type_column == "time" ||
						$value->type_column == "datetime"){

						array_push($linkTo, $value->title_column);
					}
				}
			}

			/*=============================================
			Itineración de búsqueda
			=============================================*/
			foreach ($linkTo as $key => $value) {

				if($this->idOffice == 0 || !in_array("id_office_".$module->suffix_module, array_column($module->columns, "title_column"))){

					$url = ApiUrl::name($module->title_module)."?linkTo=".ApiUrl::name($value)."&search=".ApiUrl::value(str_replace(" ", "_", $this->search))."&".ApiUrl::sort($this->orderBy."-".$this->orderMode)."&startAt=".$startAt."&endAt=".ApiUrl::int($this->limit);

				}else{

					$url = ApiUrl::name($module->title_module)."?linkTo=".ApiUrl::name($value).",id_office_".ApiUrl::name($module->suffix_module)."&search=".ApiUrl::value(str_replace(" ", "_", $this->search)).",".ApiUrl::intCsv($this->idOffice)."&".ApiUrl::sort($this->orderBy."-".$this->orderMode)."&startAt=".$startAt."&endAt=".ApiUrl::int($this->limit);

				}

				$method = "GET";
				$fields = array();

				$table = CurlController::request($url,$method,$fields);

				if($table->status == 200){

					$table = $table->results;

					if($this->idOffice == 0 || !in_array("id_office_".$module->suffix_module, array_column($module->columns, "title_column"))){
				
						$url = ApiUrl::name($module->title_module)."?linkTo=".ApiUrl::name($value)."&search=".ApiUrl::value(str_replace(" ", "_", $this->search))."&select=id_".ApiUrl::name($module->suffix_module);

					}else{

						$url = ApiUrl::name($module->title_module)."?linkTo=".ApiUrl::name($value).",id_office_".ApiUrl::name($module->suffix_module)."&search=".ApiUrl::value(str_replace(" ", "_", $this->search)).",".ApiUrl::intCsv($this->idOffice)."&select=id_".ApiUrl::name($module->suffix_module);

					}

					$totalData = CurlController::request($url,$method,$fields)->total;
					$totalPages = ceil($totalData/$this->limit);

					break;
					
				}else{

					$table = array();
				}
		
			}
			
		}else{

			if($this->idOffice == 0 || !in_array("id_office_".$module->suffix_module, array_column($module->columns, "title_column"))){

				$url = ApiUrl::name($module->title_module)."?linkTo=date_created_".ApiUrl::name($module->suffix_module)."&between1=".ApiUrl::value($this->between1)."&between2=".ApiUrl::value($this->between2)."&".ApiUrl::sort($this->orderBy."-".$this->orderMode)."&startAt=".$startAt."&endAt=".ApiUrl::int($this->limit);	

			}else{

				$url = ApiUrl::name($module->title_module)."?linkTo=date_created_".ApiUrl::name($module->suffix_module)."&between1=".ApiUrl::value($this->between1)."&between2=".ApiUrl::value($this->between2)."&".ApiUrl::sort($this->orderBy."-".$this->orderMode)."&startAt=".$startAt."&endAt=".ApiUrl::int($this->limit)."&filterTo=id_office_".ApiUrl::name($module->suffix_module)."&inTo=".ApiUrl::intCsv($this->idOffice);	
			}	

			$method = "GET";
			$fields = array();

			$table = CurlController::request($url,$method,$fields);

			if($table->status == 200){

				$table = $table->results;

				/*=============================================
				Traemos contenido total de la tabla
				=============================================*/


				if($this->idOffice == 0 || !in_array("id_office_".$module->suffix_module, array_column($module->columns, "title_column"))){
			
					$url = ApiUrl::name($module->title_module)."?linkTo=date_created_".ApiUrl::name($module->suffix_module)."&between1=".ApiUrl::value($this->between1)."&between2=".ApiUrl::value($this->between2)."&select=id_".ApiUrl::name($module->suffix_module);

				}else{

					$url = ApiUrl::name($module->title_module)."?linkTo=date_created_".ApiUrl::name($module->suffix_module)."&between1=".ApiUrl::value($this->between1)."&between2=".ApiUrl::value($this->between2)."&select=id_".ApiUrl::name($module->suffix_module)."&filterTo=id_office_".ApiUrl::name($module->suffix_module)."&inTo=".ApiUrl::intCsv($this->idOffice);
				}

				$totalData = CurlController::request($url,$method,$fields)->total;
				$totalPages = ceil($totalData/$this->limit);
				
			}else{

				$table = array();
			}

		}
	
		/*=============================================
    	Devolver la tabla en formato HTML
    	=============================================*/

    	$HTMLTable = "";


    	if(!empty($table)){

    		foreach(json_decode(json_encode($table),true) as $key => $value){

				$HTMLTable .= '<tr>
						<td>'.($key+1+$startAt).'</td>';

						if ($this->rolAdmin == "superadmin" || $module->editable_module == 1){

							$HTMLTable .= '<td>
		    					<div class="form-check formCheck">
		    						<input class="form-check-input checkItem" type="checkbox" idItem="'.base64_encode($value["id_".$module->suffix_module]).'">
		    					</div>
		    				</td>';

		    			}

					    foreach ($module->columns as $index => $item){

							if ($item->visible_column == 1){
								
    							$HTMLTable .= '<td>';

								/*=============================================
								Contenido tipo Imagen
								=============================================*/

								if($item->type_column == "image"){

									$HTMLTable .= '<a href="'.pos_url(urldecode($value[$item->title_column])).'" target="_blank" rel="noopener noreferrer">
										<img src="'.pos_url(urldecode($value[$item->title_column])).'" class="rounded" style="width:60px; height:60px; object-fit: cover; object-position:center;">
									</a>';

								/*=============================================
								Contenido tipo Video
								=============================================*/

								}else if($item->type_column == "video"){

									$HTMLTable .= '<a href="'.pos_url(urldecode($value[$item->title_column])).'" target="_blank" rel="noopener noreferrer">
										<img src="/views/assets/img/video.png" class="rounded" style="width:60px; height:60px; object-fit: cover; object-position:center;">
									</a>';

								/*=============================================
								Contenido tipo otros Archivos
								=============================================*/

								}else if($item->type_column == "file"){

									$HTMLTable .= '<a href="'.pos_url(urldecode($value[$item->title_column])).'" target="_blank" rel="noopener noreferrer">
										<img src="/views/assets/img/file.png" class="rounded" style="width:60px; height:60px; object-fit: cover; object-position:center;">
									</a>';


								/*=============================================
								Contenido tipo Boleano
								=============================================*/

								}else if($item->type_column == "boolean"){


									if($value[$item->title_column] == 1){	

										$checked = 'checked';
										$label = "ON";
									
									}else{

										$checked = '';
										$label = "OFF";
									}

									if ($this->rolAdmin == "superadmin" || $module->editable_module == 1){

										$HTMLTable .= '<div class="form-check form-switch">
										<input class="form-check-input px-3 changeBoolean" type="checkbox" id="mySwtich" '.$checked.' idItem="'.base64_encode($value["id_".$module->suffix_module]).'" table="'.$module->title_module.'" suffix="'.$module->suffix_module.'" column="'.$item->title_column.'">
										<label class="form-check-label ps-1 align-middle" for="mySwitch">'.$label.'</label>
										</div>';

									}else{

										$HTMLTable .= '<label class="form-check-label ps-1 align-middle" for="mySwitch">'.$label.'</label>';
									}

								/*=============================================
								Contenido tipo Array
								=============================================*/
							    }else if($item->type_column == "array"){

							    	$typeArray = explode(",",urldecode($value[$item->title_column]));

							    	foreach ($typeArray as $num => $elem){
								
										$HTMLTable .= '<span class="badge badge-sm badge-default rounded bg-dark py-1 px-2 mx-1 mt-1 border small">'.pos_html(TemplateController::reduceText($elem,25)).'</span>';

									}

								/*=============================================
								Contenido tipo Objetos
								=============================================*/

								}else if($item->type_column == "object"){

							    	$typeJSON = json_decode(urldecode($value[$item->title_column]));

							    	foreach ($typeJSON as $num => $elem){

							    		$HTMLTable .= '<span class="badge badge-sm badge-default rounded py-1 px-2 mx-1 mt-1 border text-dark text-uppercase small">'.pos_html($num).': '.pos_html(is_scalar($elem) ? $elem : json_encode($elem)).'</span>';

							    	}

							    /*=============================================
								Contenido tipo Enlace
								=============================================*/

								}else if($item->type_column == "link"){

							    	$HTMLTable .= '<a href="'.pos_url($value[$item->title_column]).'" target="_blank" rel="noopener noreferrer" class="badge badge-default border rounded bg-indigo">'.pos_html(TemplateController::reduceText(urldecode($value[$item->title_column]), 20)).'</a>';

								/*=============================================
								Contenido tipo Color
								=============================================*/

								}else if($item->type_column == "color"){

							    	$HTMLTable .= '<div class="rounded" style="width:25px; height:25px; background:'.pos_css_value(urldecode($value[$item->title_column])).'"></div>';

							    /*=============================================
								Contenido tipo Double
								=============================================*/

								}else if($item->type_column == "money"){

							    	$HTMLTable .= '$'.number_format((float)urldecode($value[$item->title_column]),2);

								/*=============================================
								Contenido tipo Relaciones
								=============================================*/

								}else if($item->type_column == "relations"){

									if($item->matrix_column != null && $value[$item->title_column] > 0){

										$url = "relations?rel=modules,pages&type=module,page&linkTo=type_module,title_module&equalTo=tables,".ApiUrl::value($item->matrix_column)."&select=url_page,suffix_module";
										$method = "GET";
										$array = array();

										$urlPage = CurlController::request($url,$method,$fields)->results[0]->url_page;
										$suffixModule = CurlController::request($url,$method,$fields)->results[0]->suffix_module;

										$url = ApiUrl::name($item->matrix_column).'?linkTo=id_'.ApiUrl::name($suffixModule)."&equalTo=".ApiUrl::int($value[$item->title_column]);
										$relation = CurlController::request($url,$method,$fields);
										$arrayRelation  = (array)$relation->results[0];
				
										$HTMLTable .= '<a href="'.pos_html($urlPage).'/manage/'.base64_encode($value[$item->title_column]).'" target="_blank" class="badge badge-default border rounded bg-indigo">'.pos_html(urldecode($arrayRelation[array_keys($arrayRelation)[1]])).'</a>';

									}else{

										$HTMLTable .= pos_html($value[$item->title_column]); 

									}

								/*=============================================
								Contenido tipo Órden
								=============================================*/

								}else if($item->type_column == "order"){

									$HTMLTable .= '<input type="number" class="form-control form-control-sm rounded changeOrder" value="'.pos_html($value[$item->title_column]).'" style="width:55px" idItem="'.base64_encode($value["id_".$module->suffix_module]).'" table="'.pos_html($module->title_module).'" suffix="'.pos_html($module->suffix_module).'" column="'.pos_html($item->title_column).'">';

								}else if($item->type_column == "pos"){

									$HTMLTable .= '<a href="/pos?order='.rawurlencode(urldecode($value[$item->title_column])).'" style="color:inherit">'.pos_html(urldecode($value[$item->title_column])).'</a>';

								}else if($item->type_column == "stock"){

									if($value[$item->title_column] < 50){

										$colorStock = "bg-maroon";
									}

										if($value[$item->title_column] >= 50 && $value[$item->title_column] < 100){

										$colorStock = "bg-indigo";
									}

									if($value[$item->title_column] >= 100){

										$colorStock = "bg-teal";
									}

									$HTMLTable .= '<span class="badge badge-sm badge-default '.$colorStock.' rounded py-1 px-3 mx-1 mt-1 text-uppercase small">'.pos_html($value[$item->title_column]).'</span>';

								}else{

	        						$HTMLTable .= pos_html(TemplateController::reduceText(urldecode($value[$item->title_column]),25)); 

	        					}

	        					$HTMLTable .= '</td>';

	        				}		
			
						}

				 		if ($this->rolAdmin == "superadmin" || $module->editable_module == 1){

							$HTMLTable .= '<td class="text-center">
		    					<a href="/'.pos_html($module->url_page).'/manage/'.base64_encode($value["id_".$module->suffix_module]).'/copy" class="btn btn-sm text-dark rounded m-0 p-0 border-0">
		    						<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-copy" viewBox="0 0 16 16">
									  <path fill-rule="evenodd" d="M4 2a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1zM2 5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-1h1v1a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h1v1z"/>
									</svg>
		    					</a>
			    					<a href="/'.pos_html($module->url_page).'/manage/'.base64_encode($value["id_".$module->suffix_module]).'" class="btn btn-sm text-primary rounded m-0 p-0 border-0">
			    						<i class="bi bi-pencil-square"></i>
			    					</a>
			    					<button type="button" class="btn btn-sm text-maroon rounded m-0 p-0 border-0 deleteItem" idItem="'.base64_encode($value["id_".$module->suffix_module]).'" table="'.pos_html($module->title_module).'" suffix="'.pos_html($module->suffix_module).'">
			    						<i class="bi bi-trash"></i>
			    					</button>'.InvoiceAlert::resendButton($module->title_module, $value, AjaxGuard::role()).CreditNoteUi::invoiceRowExtras($module->title_module, $value, AjaxGuard::role()).'
			    				</td>';                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           

    					}else{
							if($module->title_module == "orders"){
                                                                                                                                       
								$HTMLTable .= '
								<td class="text-center">
								<a href="/reports?id_order='.base64_encode($value["id_".$module->suffix_module]).'" class="btn btn-sm text-danger rounded m-0 p-0 border-0">
			    						<i class="bi bi-filetype-pdf"></i>
			    					</a>
									</td>';

							}

						}

				$HTMLTable .= '</tr>';

		
			}

    	}

    	$response = array(

    		"HTMLTable" => $HTMLTable,
    		"totalData" => $totalData,
    		"totalPages" => $totalPages
    	);

    	echo json_encode($response);


	}

	/*=============================================
    Cambiar estado Boleano
    =============================================*/
    public $boolChange;
    public $idItemChange;
    public $tableChange;
	public $suffixChange;
	public $columnChange;

	public function changeBooleanItems(){

		$idItems = explode(",", $this->idItemChange);
		$countChange = 0;

		foreach ($idItems as $key => $value) {

			if($this->boolChange == "false" || $this->boolChange == 0){

    			$this->boolChange = 0;
    		
    		}else{

    			$this->boolChange = 1;
    		}

    		$url = ApiUrl::name($this->tableChange)."?id=".ApiUrl::int(base64_decode($value))."&nameId=id_".ApiUrl::name($this->suffixChange)."&token=".$this->token."&table=admins&suffix=admin";
    		$method = "PUT";
    		$fields = $this->columnChange."=".$this->boolChange;

    		$updateItem = CurlController::request($url,$method,$fields);

    		if($updateItem->status == 200){

    			$countChange++;

    			if($countChange == count($idItems)){

    				echo 200;
    			}
    		}  		

		}
	}

	/*=============================================
    Cambiar selección
    =============================================*/
    public $itemSelect;
    public $idItemSelect;
    public $tableSelect;
	public $suffixSelect;
	public $columnSelect;

	public function changeSelectItems(){

		$idItems = explode(",", $this->idItemSelect);
		$countSelect = 0;

		foreach ($idItems as $key => $value) {

    		$url = ApiUrl::name($this->tableSelect)."?id=".ApiUrl::int(base64_decode($value))."&nameId=id_".ApiUrl::name($this->suffixSelect)."&token=".$this->token."&table=admins&suffix=admin";
    		$method = "PUT";
    		$fields = $this->columnSelect."=".$this->itemSelect;

    		$updateItem = CurlController::request($url,$method,$fields);

    		if($updateItem->status == 200){

    			$countSelect++;

    			if($countSelect == count($idItems)){

    				echo 200;
    			}
    		}  		

		}
	}

	/*=============================================
    Cambiar orden
    =============================================*/

    public $numOrder;
    public $idItemOrder;
    public $tableOrder;
	public $suffixOrder;
	public $columnOrder;

	public function changeOrderItems(){

		$url = ApiUrl::name($this->tableOrder)."?id=".ApiUrl::int(base64_decode($this->idItemOrder))."&nameId=id_".ApiUrl::name($this->suffixOrder)."&token=".$this->token."&table=admins&suffix=admin";
		$method = "PUT";
		$fields = $this->columnOrder."=".$this->numOrder;

		$updateItem = CurlController::request($url,$method,$fields);

		if($updateItem->status == 200){

			echo 200;
			
		}  		
	
	}

}

/*=============================================
Variables POST
=============================================*/ 

if(isset($_POST["idItemDelete"])){

	AjaxGuard::enforceTable($_POST["tableDelete"] ?? "");

	$ajax = new DynamicTablesController();
    $ajax -> idItemDelete = $_POST["idItemDelete"];
    $ajax -> tableDelete = $_POST["tableDelete"];
    $ajax -> suffixDelete = $_POST["suffixDelete"];
    $ajax -> token = AjaxGuard::token();  
    $ajax -> deleteItems();

}

/*=============================================
Devolver tabla filtrada
=============================================*/

if(isset($_POST["contentModule"])){

	$moduleRequested = json_decode($_POST["contentModule"]);
	AjaxGuard::enforceTable($moduleRequested->title_module ?? "");

	$ajax = new DynamicTablesController();
    $ajax -> contentModule = $_POST["contentModule"];
    $ajax -> orderBy = $_POST["orderBy"];  
    $ajax -> orderMode = $_POST["orderMode"]; 
    $ajax -> limit = $_POST["limit"]; 
    $ajax -> page = $_POST["page"];
    $ajax -> rolAdmin = $_POST["rolAdmin"];  
    $ajax -> search = $_POST["search"];  
    $ajax -> between1 = $_POST["between1"];  
    $ajax -> between2 = $_POST["between2"]; 
    $ajax -> idOffice = $_POST["idOffice"];
    $ajax -> loadAjaxTable();

}


/*=============================================
Cambiar estado Boleano
=============================================*/

if(isset($_POST["tableChange"])){

	AjaxGuard::enforceTable($_POST["tableChange"]);

    $ajax = new DynamicTablesController();
    $ajax -> boolChange = $_POST["boolChange"];
    $ajax -> idItemChange = $_POST["idItemChange"];
    $ajax -> tableChange = $_POST["tableChange"];
    $ajax -> suffixChange = $_POST["suffixChange"];
    $ajax -> columnChange = $_POST["columnChange"];
    $ajax -> token = AjaxGuard::token();  
    $ajax -> changeBooleanItems();

}

/*=============================================
Cambiar selección
=============================================*/

if(isset($_POST["tableSelect"])){

	AjaxGuard::enforceTable($_POST["tableSelect"]);

    $ajax = new DynamicTablesController();
    $ajax -> itemSelect = $_POST["itemSelect"];
    $ajax -> idItemSelect = $_POST["idItemSelect"];
    $ajax -> tableSelect = $_POST["tableSelect"];
    $ajax -> suffixSelect = $_POST["suffixSelect"];
    $ajax -> columnSelect = $_POST["columnSelect"];
    $ajax -> token = AjaxGuard::token();  
    $ajax -> changeSelectItems();

}

/*=============================================
Cambiar orden
=============================================*/

if(isset($_POST["tableOrder"])){

	AjaxGuard::enforceTable($_POST["tableOrder"]);

    $ajax = new DynamicTablesController();
    $ajax -> numOrder = $_POST["numOrder"];
    $ajax -> idItemOrder = $_POST["idItemOrder"];
    $ajax -> tableOrder = $_POST["tableOrder"];
    $ajax -> suffixOrder = $_POST["suffixOrder"];
    $ajax -> columnOrder = $_POST["columnOrder"];
    $ajax -> token = AjaxGuard::token();  
    $ajax -> changeOrderItems();

}


