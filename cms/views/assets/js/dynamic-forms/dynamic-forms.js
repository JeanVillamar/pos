/*=============================================
Actualizar la matriz del select
=============================================*/

$(document).on("change",".changeSelectType",function(){

	var matrix_column = $(this).val();
	var id_column = $(this).attr("idColumn");
	var title_column = $(this).attr("titleColumn");
	var pre_value = $(this).attr("preValue");
	
	var data = new FormData();
	data.append("matrix_column",matrix_column);
	data.append("id_column",id_column);
	data.append("pre_value",pre_value);
	data.append("token", localStorage.getItem("tokenAdmin"));

	$.ajax({
		url:"/ajax/dynamic-forms.ajax.php",
		method: "POST",
		data: data,
		contentType: false,
		cache: false,
		processData: false,
		success: function (response){

			$("#"+title_column).html(response);
			
		}

	})

})

/*=============================================
Adicionar un nuevo objeto
=============================================*/

$(document).on("click",".addObject",function(){

	var itemObjectLength = $(this).parent().find(".itemObject").length;
	
	$(this).parent().find(".itemsObject:last").append($(this).parent().find(".itemsObject .itemObject:first")[0].outerHTML.replace(/_0/g, "_"+itemObjectLength));

})


/*=============================================
Quitar un objeto
=============================================*/

function removeObject(column, position, event){

	var row = $(event.target).closest(".itemObject");

	if(row.closest(".itemsObject").find(".itemObject").length <= 1){

		fncToastr("error", "Debe existir un item de objeto");

		return;
	}

	row.remove();

	changeItemObject(column);

}

/*=============================================
Función cuando cambia el objeto
=============================================*/

function changeItemObject(column){

	var propertyObject = $(".propertyObject."+column);
	var valueObject = $(".valueObject."+column);

	$("#"+column).val(fncPairsToJson(propertyObject, valueObject));
}

/*=============================================
Convertir campos propiedad/valor a JSON (en el orden del formulario)
=============================================*/

function fncPairsToJson(properties, values){

	var pairs = properties.toArray().map((property,i)=>
		JSON.stringify($(property).val())+":"+JSON.stringify($(values[i]).val())
	);

	return "{"+pairs.join(",")+"}";

}

/*=============================================
Adicionar un nuevo item para el json
=============================================*/

$(document).on("click",".addJson",function(){

	var itemJsonLength = $(this).parent().find(".itemJson").length;
	
	$(this).parent().find(".itemsJson:last").append($(this).parent().find(".itemsJson .itemJson:first")[0].outerHTML.replace(/_0/g, "_"+itemJsonLength));

})

/*=============================================
Quitar un objeto
=============================================*/

function removeJson(column, position,event){

	var row = $(event.target).closest(".itemJson");

	if(row.closest(".jsonGroup").find(".itemJson").length <= 1){

		fncToastr("error", "Debe existir un item de objeto");

		return;
	}

	row.remove();

	changeItemJson(column);

}

/*=============================================
Adicionar un grupo de objetos
=============================================*/

$(document).on("click",".addJsonGroup",function(){

	var jsonGroupLength = $(this).parent().find(".jsonGroup").length;

	$(this).parent().find(".jsonGroup:last").after($(this).parent().find(".jsonGroup:first")[0].outerHTML.replace(/0_/g, jsonGroupLength+"_"));

})

/*=============================================
Remover un grupo de objetos
=============================================*/
function removeJsonGroup(column, position, event){

	if(position == "0_"){

		fncToastr("error", "Debe existir un grupo de objetos");

		return;

	}

	$(event.target).closest(".jsonGroup").remove();

	changeItemJson(column);

}

/*=============================================
Función cuando cambia el Json
=============================================*/

function changeItemJson(column){

	var jsonGroup = $(".jsonGroup."+column);

	var groups = [];

	jsonGroup.each((f)=>{

		var propertyJson = $("."+$(jsonGroup[f]).attr("position")+"propertyJson."+column);
		var valueJson = $("."+$(jsonGroup[f]).attr("position")+"valueJson."+column);

		groups.push(fncPairsToJson(propertyJson, valueJson));

	})

	$("#"+column).val("["+groups.join(",")+"]");
}

/*=============================================
Abrir ventana modal de archivos
=============================================*/

$(document).on("click",".myFiles",function(){

	$("#myFiles").modal("show");

	var input = $(this).parent().find("input");

	$("#myFiles").on('shown.bs.modal', function () {

		$(".modal-body").find(".copyLink").append().html(`<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-bar-down" viewBox="0 0 16 16">
  <path fill-rule="evenodd" d="M1 3.5a.5.5 0 0 1 .5-.5h13a.5.5 0 0 1 0 1h-13a.5.5 0 0 1-.5-.5M8 6a.5.5 0 0 1 .5.5v5.793l2.146-2.147a.5.5 0 0 1 .708.708l-3 3a.5.5 0 0 1-.708 0l-3-3a.5.5 0 0 1 .708-.708L7.5 12.293V6.5A.5.5 0 0 1 8 6"/>
</svg> `)


		$(document).on("click",".copyLink",function(){

			$(input).val($(this).attr("copy"));

			$("#myFiles").modal("hide");

		})
	})
})

/*=============================================
Cambiar la tabla de relaciones
=============================================*/

$(document).on("change",".changeRelations",function(){

	var selectRelations = $(this).parent().find(".selectRelations");

	$(selectRelations).html('');

	var table = $(this).val();
	var id_column = $(this).attr("idColumn");
	
	var data = new FormData();
	data.append("table",table);
	data.append("id_column",id_column);
	data.append("token", localStorage.getItem("tokenAdmin"));

	$.ajax({
		url:"/ajax/dynamic-forms.ajax.php",
		method: "POST",
		data: data,
		contentType: false,
		cache: false,
		processData: false,
		success: function (response){
			
			if(JSON.parse(response).length > 0){

				JSON.parse(response).forEach((e,i)=>{

					var values = Object.values(e);

					$(selectRelations).append($("<option>").val(values[0]).text(values[0]+" - "+values[1]))

				})

			}	
			
		}

	})

})

/*=============================================
Actualizar la matriz de ChatGPT
=============================================*/

$(document).on("change",".changeChatGPT",function(){

	fncMatPreloader("on");
	fncSweetAlert("loading", "Esperando respuesta de ChatGPT...", "");

	var matrix_prompt = $(this).val();
	var id_prompt = $(this).attr("idPrompt");
	var title_prompt = $(this).attr("titlePrompt");
	
	var data = new FormData();
	data.append("matrix_prompt",matrix_prompt);
	data.append("id_prompt",id_prompt);
	data.append("token", localStorage.getItem("tokenAdmin"));

	$.ajax({
		url:"/ajax/dynamic-forms.ajax.php",
		method: "POST",
		data: data,
		contentType: false,
		cache: false,
		processData: false,
		success: function (response){

			fncMatPreloader("off");
			fncSweetAlert("close", ".", "");

			//sin respuesta (no se guardó el prompt o no se generó texto): conservar el contenido
			if(matrix_prompt != "" && response.trim() == ""){

				fncToastr("error", "No se pudo generar el contenido. Recarga la página para comprobar si el prompt se guardó");

				return;
			}

			$("#"+title_prompt).summernote('code', response);
			
		}

	})

})



