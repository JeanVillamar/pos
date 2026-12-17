/*=============================================
JD SLIDER
=============================================*/

$(".jd-slider").jdSlider({
  wrap: ".slide-inner",
  slideShow: 4,
  slideToScroll: 2,
  isLoop: true,
  responsive: [
    {
      viewSize: 500,
      settings: {
        slideShow: 1,
        slideToScroll: 1,
      },
    },
  ],
});

/*=============================================
CARGAR MÁS PRODUCTOS
=============================================*/

$(document).on("click", "#loadPageProducts", function () {
  if (
    Number($("#currentPageProducts").val()) <
    Number($("#totalPagesProducts").val())
  ) {
    var nextPage = Number($("#currentPageProducts").val()) + 1;

    if (Number($("#totalPagesProducts").val()) == nextPage) {
      $("#loadPageProducts").addClass("d-none");
      $("#loadPageProducts").removeClass("d-block");
    }

    $("#currentPageProducts").val(nextPage);

    var limit = Number($("#limitProduct").val());
    var startAt = nextPage * limit - limit;
    var category = $("#filterByCategory").val();
    var search = $("#searchProduct").val();

    loadMoreProducts(limit, startAt, category, search);
  } else {
    $("#loadPageProducts").addClass("d-none");
    $("#loadPageProducts").removeClass("d-block");
  }
});

/*=============================================
FILTRAR PRODUCTOS POR CATEGORÍAS
=============================================*/

$(document).on("click", ".loadCategory", function () {
  var category = $(this).attr("idCategory");
  $("#filterByCategory").val(category);

  var limit = Number($("#limitProduct").val());
  var startAt = 0;
  $("#currentPageProducts").val(1);
  var search = $("#searchProduct").val();

  loadMoreProducts(limit, startAt, category, search);
});

/*=============================================
FILTRAR PRODUCTOS POR BÚSQUEDA
=============================================*/

$(document).on("keyup", "#searchProduct", function () {
  var search = $(this).val();

  var limit = Number($("#limitProduct").val());
  var startAt = 0;
  $("#currentPageProducts").val(1);
  var category = $("#filterByCategory").val();

  loadMoreProducts(limit, startAt, category, search);
});

/*=============================================
FUNCIÓN PARA CARGAR MÁS PRODUCTOS
=============================================*/

function loadMoreProducts(limit, startAt, category, search) {
  if (search == "") {
    fncSweetAlert("loading", "Cargando productos...", "");
  }
  // #idOffice es la variable oculta que la podemos encontrar en catalog.php
  var data = new FormData();
  data.append("limit", limit);
  data.append("startAt", startAt);
  data.append("category", category);
  data.append("search", search);
  data.append("idOffice", $("#idOffice").val());

  $.ajax({
    url: "/ajax/pos.ajax.php",
    method: "POST",
    data: data,
    contentType: false,
    cache: false,
    processData: false,
    success: function (response) {
      if (JSON.parse(response).htmlProducts != "") {
        if (startAt == 0) {
          $(".viewProducts").html(JSON.parse(response).htmlProducts);
        } else {
          $(".viewProducts").append(JSON.parse(response).htmlProducts);
        }

        if (
          JSON.parse(response).totalPagesProducts > 1 &&
          $("#currentPageProducts").val() <
            JSON.parse(response).totalPagesProducts
        ) {
          $("#loadPageProducts").removeClass("d-none");
          $("#loadPageProducts").addClass("d-block");
        }

        if (
          JSON.parse(response).totalPagesProducts <= 1 &&
          $("#currentPageProducts").val() == 1
        ) {
          $("#loadPageProducts").addClass("d-none");
          $("#loadPageProducts").removeClass("d-block");
        }
      }

      fncSweetAlert("close", "", "");
    },
  });
}

/*=============================================
CREAR NUEVA ÓRDEN
=============================================*/

$(document).on("click", ".newOrder", function () {
  if ($("#orderHeader").attr("mode") == "on") {
    if ($("#clientList").val() == "") {
      fncToastr(
        "error",
        "Antes de crear otra orden, agregue cliente a la orden actual"
      );

      return;
    }
  }
  // #idOffice es la variable oculta que la podemos encontrar en catalog.php
  if ($("#idOffice").val() > 0) {
    var data = new FormData();
    data.append("order", "new");
    data.append("idOffice", $("#idOffice").val());
    data.append("seller", $("#seller").attr("idAdmin"));
    data.append("token", localStorage.getItem("tokenAdmin"));

    $.ajax({
      url: "/ajax/pos.ajax.php",
      method: "POST",
      data: data,
      contentType: false,
      cache: false,
      processData: false,
      success: function (response) {
        if (response == "current cash error") {
          fncToastr("error", "No hay caja abierta el día de hoy");

          return;
        } else if (response == "yesterday cash error") {
          fncToastr("error", "No ha cerrado caja del día anterior");

          return;
        } else if (response == "logout") {
          fncSweetAlert(
            "error",
            "Token vencido, debe iniciar sesión nuevamente",
            setTimeout(() => {
              window.location = "/logout";
            }, 1250)
          );
        } else {
          if (JSON.parse(response).type == "new") {
            fncToastr("success", "Orden creada con éxito");
          }

          $(".removeOrder").attr(
            "idOrder",
            JSON.parse(response).transaction_order
          );

          /*=============================================
	   				Organizamos cabecera de la orden
	   				=============================================*/

          $("#orderHeader").attr("mode", "on");
          $("#orderHeader").attr("idOrder", JSON.parse(response).id_order);
          $("#orderHeader").removeClass("bg-light");
          $("#orderHeader").addClass("backColor");
          $("#orderHeader h6").html(
            "Orden # " + JSON.parse(response).transaction_order
          );

          /*=============================================
	   				Habilitamos la opción de agregar cliente
	   				=============================================*/

          $("#addClient").removeClass("d-none");

          /*=============================================
	   				Habilitar módulo de productos añadidos
	   				=============================================*/

          $("#countProduct").removeClass("bg-light");
          $("#countProduct").addClass("backColor");
          $("#cleanListProduct").removeClass("d-none");
          $("#cleanListProduct").attr("idOrder", JSON.parse(response).id_order);
          $("#addProduct").html("");

          /*=============================================
	   				Habilitar módulo de totales
	   				=============================================*/

          $("#granTotal").removeClass("bg-light");
          $("#granTotal").addClass("bg-blue");

          /*=============================================
	   				Habilitar métodos de pago
	   				=============================================*/

          $("#payMethods").show();
        }
      },
    });
  } else {
    fncToastr("error", "Asignar sucursal a esta orden");
  }
});

/*=============================================
Elegir Cliente
=============================================*/

$(document).on("change", "#clientList", function () {
  updateOrder();
});

/*=============================================
Agregar nuevo Cliente
=============================================*/

$(document).on("click", "#addClient", function () {
  $("#modalClient").modal("show");
  //después de que aparezca la ventan modal
  $("#modalClient").on("shown.bs.modal", function () {
    $(".alertClient").remove();

    /*=============================================
    	variables formulario de cliente
    	=============================================*/

    var name_client = "";
    var surname_client = "";
    var dni_client = "";
    var email_client = "";
    var phone_client = "";
    var address_client = "";

    /*=============================================
    	Capturamos cambios en el formulario de cliente
    	=============================================*/

    $(".changeFormClient").change(function () {
      name_client = $("#name_client").val();
      surname_client = $("#surname_client").val();
      dni_client = $("#dni_client").val();
      email_client = $("#email_client").val();
      phone_client = $("#phone_client").val();
      address_client = $("#address_client").val();
    });

    /*=============================================
    	guardar formulario de cliente
    	=============================================*/

    $("#btnAddClient").click(function () {
      if (
        name_client != "" &&
        surname_client != "" &&
        dni_client != "" &&
        email_client != "" &&
        phone_client != "" &&
        address_client != ""
      ) {
        var data = new FormData();
        data.append("name_client", name_client);
        data.append("surname_client", surname_client);
        data.append("dni_client", dni_client);
        data.append("email_client", email_client);
        data.append("phone_client", phone_client);
        data.append("address_client", address_client);
        data.append("idOffice", $("#idOffice").val());
        data.append("token", localStorage.getItem("tokenAdmin"));

        $.ajax({
          url: "/ajax/pos.ajax.php",
          method: "POST",
          data: data,
          contentType: false,
          cache: false,
          processData: false,
          success: function (response) {
            if (response == "logout") {
              fncSweetAlert(
                "error",
                "Token vencido, debe iniciar sesión nuevamente",
                setTimeout(() => {
                  window.location = "/logout";
                }, 1250)
              );
            } else {
              $("#clientList").append(`

		    					<option value="${response}" selected>${name_client} ${surname_client} ${dni_client}</option>

		    				 `);

              $("#modalClient").modal("hide");

              fncToastr("success", "El cliente se ha agregado con éxito");

              updateOrder();
            }
          },
        });
      } else {
        $(this)
          .parent()
          .parent()
          .before(
            `<div class="alert alert-danger rounded mx-3 alertClient">No pueden ir campos vacíos </div>`
          );
      }
    });
  });
});

/*=============================================
Agregar Producto
=============================================*/

$(document).on("click", ".addProductPos", function () {
  fncSweetAlert("loading", "Cargando producto...", "");

  /*=============================================
	Subir el scroll a la parte superior
	=============================================*/

  // Detectar si el usuario está en móvil o en una pantalla grande
  if (window.innerWidth >= 768) {
    // Pantallas grandes (escritorio/tablet)
    window.scrollTo({ top: 0, behavior: "smooth" });
  } else {
    // Dispositivos móviles (scroll hacia abajo)
    window.scrollTo({ top: document.body.scrollHeight, behavior: "smooth" });
  }

  if ($("#orderHeader").attr("mode") == "on") {
    if ($("#clientList").val() == "") {
      fncToastr("error", "Antes de agregar producto elige un cliente");

      return;
    }

    var data = new FormData();
    data.append("idProduct", $(this).attr("idProduct")); //this dado que este atributo es del botón
    data.append("idOrder", $("#orderHeader").attr("idOrder"));
    data.append("idClient", $("#clientList").val());
    data.append("seller", $("#seller").attr("idAdmin"));
    data.append("idOffice", $("#idOffice").val());
    data.append("token", localStorage.getItem("tokenAdmin"));

    $.ajax({
      url: "/ajax/pos.ajax.php",
      method: "POST",
      data: data,
      contentType: false,
      cache: false,
      processData: false,
      success: function (response) {
        fncSweetAlert("close", "", "");

        if (response.startsWith("stock|")) {
          fncToastr("error", response.split("|")[1]);
        } else if (response == "logout") {
          fncSweetAlert(
            "error",
            "Token vencido, debe iniciar sesión nuevamente",
            setTimeout(() => {
              window.location = "/logout";
            }, 1250)
          );
        } else if (response == "product exist") {
          fncToastr("error", "El producto ya está agregado a la orden");
        } else if (response == "error server") {
          fncToastr("error", "No se pudo agregar el producto, intente de nuevo");
        } else if (response == "error order") {
          fncToastr(
            "error",
            "La orden no está disponible. Genere una nueva orden e intente de nuevo"
          );
        } else if (response == "locked") {
          fncToastr("error", "La orden está siendo procesada, intente de nuevo en unos segundos");
        } else {
          /*=============================================
	        		Pintar en el HTML el producto agregado
	        		=============================================*/

          $("#addProduct").append(response);

          /*=============================================
	        		Calcular los totales de la orden
	        		=============================================*/

          calculateProducts();
        }
      },
    });
  } else {
    fncToastr("error", "Antes de agregar producto genere una orden");
  }
});

/*=============================================
Manipular Cantidad con botones
=============================================*/

$(document).on("click", ".btnQty", function () {
  /*=============================================
	Capturar id del producto de la clase que estamos capturando (.btnQty)
	=============================================*/

  var key = $(this).attr("key");

  /*=============================================
	Disminuir cantidad
	=============================================*/

  if ($(this).attr("type") == "btnMin") {
    if (Number($(".showQuantity_" + key).val()) > 1) {
      $(".showQuantity_" + key).val(
        Number($(".showQuantity_" + key).val()) - 1
      );
    }
  }

  /*=============================================
	Aumentar cantidad
	=============================================*/

  if ($(this).attr("type") == "btnMax") {
    $(".showQuantity_" + key).val(Number($(".showQuantity_" + key).val()) + 1);
  }

  changeQuantity(key);
});

/*=============================================
Manipular Cantidad manualmente
=============================================*/

$(document).on("change", ".showQuantity", function () {
  if ($(this).val() < 1) {
    $(this).val(1);

    fncToastr("error", "No puede ingresar número inferior a 1");
    return;
  }

  changeQuantity($(this).attr("key"));
});


// Modificar precio manualmente
$(document).on("change", ".modifyPriceProduct", function () {
  /*=============================================
  Capturamos el id del producto
  =============================================*/

  var key = $(this).attr("key");
  console.log("KEY: " + key);
  
  /*=============================================
  Capturamos el nuevo precio
  =============================================*/

  var newPrice = $(this).val();
  console.log("NUEVO PRECIO: " + newPrice);

  if (newPrice < 0) {
    fncToastr("error", "No puede ingresar un número negativo");
    $(this).val($(".pricePurchase_" + key).attr("originalPricePurchase"));
    return;
  }

  /*=============================================
  Actualizamos el precio de compra
  =============================================*/

  $(".pricePurchase_" + key).attr("originalPricePurchase", newPrice);
  $(".pricePurchase_" + key).attr("pricePurchase", newPrice);
  $(".pricePurchase_" + key).html(money(newPrice));

  changeQuantity(key);
});


/*=============================================
Cambio de cantidad (recibe el id del producto)
=============================================*/

// One change at a time and in order, so an old answer never replaces a newer quantity
let quantityQueue = $.when();
const lastQuantityChange = {};

function changeQuantity(key) {
  showSubtotal(key);

  const change = (lastQuantityChange[key] = {});
  const data = new FormData();

  data.append("idSaleUpdate", $(".deleteSale_" + key).attr("idSale"));
  data.append("qtySale", $(".showQuantity_" + key).val());
  data.append("token", localStorage.getItem("tokenAdmin"));

  const send = () => sendQuantity(key, data, () => lastQuantityChange[key] === change);

  quantityQueue = quantityQueue.then(send, send);
}

function showSubtotal(key) {
  /*=============================================
	Capturamos descuento
	=============================================*/

  var discount = Number($(".deleteSale_" + key).attr("discountSale"));

  /*=============================================
	Actualizamos subtotal
	=============================================*/

  //var pricePurchase =   Number($(".pricePurchase_"+key).attr("originalPricePurchase")) * $(".showQuantity_"+key).val() - (Number($(".pricePurchase_"+key).attr("originalPricePurchase"))*$(".showQuantity_"+key).val()*(discount/100));
  //se aplicó factor común para simplificar el código
  // rounded to cents per line, like the server (posmoney.js)
  var pricePurchase = posLineSubtotal(
    Number($(".pricePurchase_" + key).attr("originalPricePurchase")),
    $(".showQuantity_" + key).val(),
    discount
  );
  //console.log(pricePurchase);
  $(".pricePurchase_" + key).attr("pricePurchase", pricePurchase);
  $(".pricePurchase_" + key).html(money(pricePurchase.toFixed(2)));

}

/*=============================================
Actualizamos cantidad y subtotal en base de datos
=============================================*/

function sendQuantity(key, data, isLast) {
  return $.ajax({
    url: "/ajax/pos.ajax.php",
    method: "POST",
    data: data,
    contentType: false,
    cache: false,
    processData: false,
    success: function (response) {
      if (response == "logout") {
        fncSweetAlert("error", "Token vencido, debe iniciar sesión nuevamente", "");
        setTimeout(() => {
          window.location = "/logout";
        }, 1250);
      } else if (response.startsWith("stock|")) {
        // "stock|message|stored quantity": nothing was saved, show again what there was
        if (isLast()) {
          fncToastr("error", response.split("|")[1]);
          $(".showQuantity_" + key).val(response.split("|").pop());
          showSubtotal(key);
          calculateProducts();
        }
      } else if (response == "error qty" || response == "error totals" || response == "locked" || response == "completed") {
        // The server kept the stored quantity: show it again instead of the optimistic value
        fncSweetAlert("error", "No se pudo actualizar la cantidad, se restaura la orden", "");
        setTimeout(() => {
          window.location.reload();
        }, 1250);
      } else {
        /*=============================================
				Calculamos Productos
				=============================================*/

        calculateProducts();
      }
    },
  });
}

/*=============================================
Eliminar producto de la orden
=============================================*/

/**
 * Handles the click event for deleting a product from the order.
 * Prompts the user for confirmation before proceeding with the deletion.
 * If confirmed, sends an AJAX request to remove the product from the server.
 * Updates the UI and recalculates the order totals upon successful deletion.
 *
 * @param {Object} event - The event object associated with the click event.
 * @param {string} event.target - The DOM element that triggered the event.
 * @param {string} event.target.idSale - The ID of the sale to be deleted.
 */
$(document).on("click", ".deleteSale", function () {
  var idSale = $(this).attr("idSale");
  var elem = $(this);

  fncSweetAlert("confirm", "¿Está seguro de borrar este producto?", "").then(
    (resp) => {
      if (resp) {
        var data = new FormData();
        data.append("idSaleDelete", idSale);
        data.append("token", localStorage.getItem("tokenAdmin"));

        $.ajax({
          url: "/ajax/pos.ajax.php",
          method: "POST",
          data: data,
          contentType: false,
          cache: false,
          processData: false,
          success: function (response) {
            if (response == "logout") {
              fncSweetAlert(
                "error",
                "Token vencido, debe iniciar sesión nuevamente",
                setTimeout(() => {
                  window.location = "/logout";
                }, 1250)
              );
            } else if (response == "busy") {
              fncToastr("error", "La orden se está procesando, intente de nuevo.");
            } else if (response == "error") {
              // no se va a poder borrar este producto porque ya se ha vendido

              fncToastr("error", "El producto no se puede remover");
            } else {
              fncToastr("success", "El producto se ha removido correctamente");

              $(elem).parent().parent().remove();

              calculateProducts();
            }
          },
        });
      }
    }
  );
});

/*=============================================
Limpiar productos añadidos
=============================================*/

$(document).on("click", "#cleanListProduct", function () {
  //si no hay productos añadidos dado que no hay filas en la tabla
  if ($("#addProduct tr").length == 0) {
    fncToastr("error", "No hay productos a remover");
    return;
  }

  var idOrderSale = $(this).attr("idOrder");

  fncSweetAlert(
    "confirm",
    "¿Está seguro de borrar estos productos añadidos?",
    ""
  ).then((resp) => {
    if (resp) {
      fncSweetAlert("loading", "Eliminando productos...", "");

      var data = new FormData();
      data.append("idOrderSale", idOrderSale);
      data.append("token", localStorage.getItem("tokenAdmin"));

      $.ajax({
        url: "/ajax/pos.ajax.php",
        method: "POST",
        data: data,
        contentType: false,
        cache: false,
        processData: false,
        success: function (response) {
          fncSweetAlert("close", "", "");

          if (response == "busy") {
            fncToastr("error", "La orden se está procesando, intente de nuevo.");
          } else if (response == "error") {
            fncToastr("error", "Los productos no se pueden remover");
          } else if (response == "logout") {
            fncSweetAlert(
              "error",
              "Token vencido, debe iniciar sesión nuevamente",
              setTimeout(() => {
                window.location = "/logout";
              }, 1250)
            );
          } else {
            fncToastr("success", "Los productos se han removido correctamente");

            $("#addProduct").html("");

            calculateProducts();
          }
        },
      });
    }
  });
});



/*=============================================
Cálculos de productos
=============================================*/

function calculateProducts(){

	/*=============================================
	Contabilizamos el total de productos
	=============================================*/

	var showQuantity = $(".showQuantity");
	var totalQty = 0;

	showQuantity.each((i)=>{

		totalQty  += Number($(showQuantity[i]).val());
	
	})

	$("#countProduct").html(totalQty);

	/*=============================================
	Contabilizamos los subtotales
	=============================================*/

	var pricePurchase = $(".pricePurchase");

	// Subtotal and tax are rounded per line exactly like the server (posmoney.js), so the
	// total shown here is the one checkout recomputes
	var orderLines = [];

	$(".deleteSale").each((i)=>{

		orderLines.push({
			price: Number($(pricePurchase[i]).attr("originalPricePurchase")),
			qty: Number($(showQuantity[i]).val()),
			discount: Number($(".deleteSale").eq(i).attr("discountSale")),
			taxRate: Number($(".deleteSale").eq(i).attr("taxSale"))
		});
	})

	var orderTotals = posOrderTotals(orderLines);
	var totalPricePurchase = orderTotals.subtotal;

	/*=============================================
	Subtotal
	=============================================*/

	$("#subtotal").attr("subtotal",totalPricePurchase.toFixed(2));
	$("#subtotal").html(money(totalPricePurchase.toFixed(2)));

	/*=============================================
	Contabilizamos los descuentos e impuestos
	=============================================*/

	var deleteSale = $(".deleteSale"); //boton de eliminar producto para poder recorrer cada elemento de la lista
	var calculateDiscount = 0;
	var totalPriceDiscount = 0;
	var totalPriceTax = orderTotals.tax;

	deleteSale.each((i)=>{

		// calculateDiscount = Number($(pricePurchase[i]).attr("pricePurchase")) * (Number($(deleteSale[i]).attr("discountSale"))/100);
    calculateDiscount = Number($(pricePurchase[i]).attr("originalPricePurchase")) * (Number($(deleteSale[i]).attr("discountSale"))/100) * Number($(showQuantity[i]).val());
		totalPriceDiscount += calculateDiscount;

	})


	/*=============================================
	Descuento
	=============================================*/

	$("#discount").attr("discount",totalPriceDiscount.toFixed(2));
	$("#discount").html(money(totalPriceDiscount.toFixed(2)));

	/*=============================================
	Impuesto
	=============================================*/

	$("#tax").attr("tax",totalPriceTax.toFixed(2));
	$("#tax").html(money(totalPriceTax.toFixed(2)));

	/*=============================================
	Gran Total
	=============================================*/

	// var total = Number($("#subtotal").attr("subtotal")) - Number($("#discount").attr("discount")) + Number($("#tax").attr("tax"));
  var total = Number($("#subtotal").attr("subtotal")) + Number($("#tax").attr("tax"));

	$("#granTotal span").attr("granTotal",total.toFixed(2));
	$("#granTotal span").html(money(total.toFixed(2)));

	/*=============================================
	Actualizar Órden
	=============================================*/

	updateOrder();

}

/*=============================================
Limpiar la orden activa en pantalla
=============================================*/

function resetPosOrder() {
  $("#modalPayMethod").modal("hide");

  $("#orderHeader").attr("mode", "off");
  $("#orderHeader").attr("idOrder", "");
  $("#orderHeader").removeClass("backColor");
  $("#orderHeader").addClass("bg-light");
  $("#orderHeader h6").html("Orden # 0000000000");

  $(".removeOrder").attr("idOrder", "");
  $("#cleanListProduct").attr("idOrder", "");
  $("#cleanListProduct").addClass("d-none");

  $("#addClient").addClass("d-none");
  $("#clientList").val("").trigger("change.select2");

  $("#addProduct").html("");
  calculateProducts();

  $("#countProduct").removeClass("backColor");
  $("#countProduct").addClass("bg-light");
  $("#granTotal").removeClass("backColor bg-blue");
  $("#granTotal").addClass("bg-light");

  $("#payMethods").hide();
  $("#idOrderPay").val("");
  $("#methodPay").val("");
  $("#transferPay").val("");
  $("#cashPay").val("");
  $("#returnPay").val("");
  $("#idTransferPay").val("");
  $("#clientInvoice").prop("checked", false);
}

/*=============================================
Actualizar cambios en la orden
=============================================*/

function updateOrder() {
  if ($("#orderHeader").attr("mode") == "on") {
    var idOrder = $("#orderHeader").attr("idOrder");
    var idClient = $("#clientList").val();
    var subtotalOrder = $("#subtotal").attr("subtotal");
    var discountOrder = $("#discount").attr("discount");
    var taxOrder = $("#tax").attr("tax");
    var totalOrder = $("#granTotal span").attr("granTotal");

    var data = new FormData();
    data.append("idOrderUpdate", idOrder);
    data.append("idClient", idClient);
    data.append("token", localStorage.getItem("tokenAdmin"));

    $.ajax({
      url: "/ajax/pos.ajax.php",
      method: "POST",
      data: data,
      contentType: false,
      cache: false,
      processData: false,
      success: function (response) {
        if (response == "logout") {
          fncSweetAlert("error", "Token vencido, debe iniciar sesión nuevamente", "");
          setTimeout(() => {
            window.location = "/logout";
          }, 1250);
        } else if (response != "ok") {
          // "locked" (another session holds the order) or "completed": the server kept the
          // persisted client, so show it again instead of the unsaved selection
          fncSweetAlert("error", "No se pudo cambiar el cliente de la orden, se restaura la orden", "");
          setTimeout(() => {
            window.location.reload();
          }, 1250);
        }
      },
    });
  }
}

/*=============================================
ELIMINAR ÓRDEN
=============================================*/

$(document).on("click", ".removeOrder", function () {
  var idOrder = $(this).attr("idOrder");

  fncSweetAlert("confirm", "¿Está seguro de remover esta orden?", "").then(
    (resp) => {
      if (resp) {
        fncSweetAlert("loading", "Eliminando Orden...", "");

        var data = new FormData();
        data.append("idOrderDelete", idOrder);
        data.append("token", localStorage.getItem("tokenAdmin"));

        $.ajax({
          url: "/ajax/pos.ajax.php",
          method: "POST",
          data: data,
          contentType: false,
          cache: false,
          processData: false,
          success: function (response) {
            fncSweetAlert("close", "", "");

            if (response == "error") {
              fncToastr("error", "La orden no se puede remover");
            } else if (response == "logout") {
              fncSweetAlert(
                "error",
                "Token vencido, debe iniciar sesión nuevamente",
                setTimeout(() => {
                  window.location = "/logout";
                }, 1250)
              );
            } else {
              fncSweetAlert(
                "success",
                "La orden se ha removido con éxito",
                setTimeout(() => location.reload(), 1250)
              );
            }
          },
        });
      }
    }
  );
});

/*=============================================
Ventana Modal de pagos
=============================================*/

$(document).on("click", ".payMethod", function () {
  //si es igual a 0 quiere decir que no hay productos añadidos
  if ($("#addProduct tr").length == 0) {
    fncToastr("error", "No hay productos añadidos");
    return;
  }

  var method = $(this).attr("method");

  $("#modalPayMethod").modal("show");

  $("#modalPayMethod").on("shown.bs.modal", function () {
    $("#idOrderPay").val($("#orderHeader").attr("idOrder"));
    $("#methodPay").val(method);
    // What the cashier sees; the server only compares it with the stored values
    $("#clientPay").val($("#clientList").val());
    $("#totalPay").val($("#granTotal span").attr("granTotal"));

    /*=============================================
		Ocultar todos los métodos
		=============================================*/

    var allMethods = $(".allMethods");

    allMethods.each((i) => {
      //ocultar todos los métodos
      $(allMethods[i]).hide();
    });

    /*=============================================
		Activar formulario efectivo
		=============================================*/

    if (method == "efectivo") {
      $("#typePay").html("en efectivo");

      $("#methodCash").show();

      $("#totalPayCash").val($("#granTotal span").attr("granTotal"));

      /*=============================================
			Mostrar la diferencia
			=============================================*/

      $(document).on("change", "#cashPay", function () {
        var total = Number($("#granTotal span").attr("granTotal"));
        var cash = Number($(this).val());

        $("#returnPay").val((cash - total).toFixed(2));

        if (cash - total < 0) {
          $("#returnPay").after(
            `<div class="alert alert-danger rounded mt-3 alertReturn">El monto a devolver no puede ser negativo</div>`
          );
        } else {
          $(".alertReturn").remove();
        }
      });

      $("#idTransferPay").attr("required", false);
    }

    /*=============================================
		Activar formulario transferencia
		=============================================*/

    if (method == "transferencia") {
      $("#typePay").html("con transferencia");

      $("#methodTransfer").show();

      $("#totalPayTransfer").val($("#granTotal span").attr("granTotal"));

      $("#idTransferPay").attr("required", true);

      /*=============================================
			Guardar el Id de la Transferencia
			=============================================*/

      $(document).on("change", "#idTransferPay", function () {
        $("#transferPay").val($(this).val());
      });
    }

    /*=============================================
		Activar formulario Tarjeta
		=============================================*/

    if (method == "tarjeta") {
      $("#typePay").html("con tarjeta");

      $("#methodCard").show();

      $("#totalPayCard").val($("#granTotal span").attr("granTotal"));

      $("#idTransferPay").attr("required", false);
    }
  });
});

/*=============================================
Remover alertas del POS
=============================================*/

if ($(".alertPos").length > 0) {
  // The reason goes in the window: the alert itself is at the end of the page. It waits for
  // the products, because their loading notice uses the same window and closes it
  const reason = $(".alertPos").first().text();
  const showReason = () => fncSweetAlert("error", reason, "/pos");

  $(window).on("load", () => setTimeout(() => ($.active > 0 ? $(document).one("ajaxStop", showReason) : showReason()), 0));

  setTimeout(() => {
    $(".alertPos").remove();
  }, 10000);
}
