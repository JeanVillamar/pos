/*=============================================
Page Informes: asks for the numbers of a period and draws them.
Names come from the database: they are written as text, never as HTML.
=============================================*/
(function(){

	var form = document.getElementById("reportFilters");
	var body = document.getElementById("reportBody");
	var dates = document.getElementById("reportDates");

	if(!form){ return; }

	var request = null;
	var redraw = null;

	var number = new Intl.NumberFormat("en-US");
	var currency = new Intl.NumberFormat("en-US", {style: "currency", currency: "USD"});
	var compact = new Intl.NumberFormat("en-US", {notation: "compact", maximumFractionDigits: 1});
	var money = function(value){ return currency.format(value); };

	/* el("p", {class: "x"}, "text", child...) */
	function el(name, attributes){

		var svg = ["svg", "path", "line", "circle", "text", "rect"].indexOf(name) >= 0;
		var node = svg ? document.createElementNS("http://www.w3.org/2000/svg", name) : document.createElement(name);

		Object.keys(attributes || {}).forEach(function(key){ node.setAttribute(key, attributes[key]); });
		Array.prototype.slice.call(arguments, 2).forEach(function(child){ node.append(child); });

		return node;
	}

	function day(text, long){

		var parts = text.split("-").map(Number);
		var options = parts.length === 2 ? {month: "short", year: long ? "numeric" : undefined} : {day: "numeric", month: "short", year: long ? "numeric" : undefined};

		return new Date(parts[0], parts[1] - 1, parts[2] || 1).toLocaleDateString("es-EC", options);
	}

	/*=============================================
	Headline numbers
	=============================================*/

	function kpi(title, data, format, small){

		var card = el("div", {class: "report-card report-kpi" + (small ? " small" : "")}, el("span", {}, title), el("b", {}, format(data.valor)));

		if(!small){

			var change = data.cambio;
			var text = change === null ? "Sin datos antes para comparar" : change === 0 ? "Igual que antes" : (change > 0 ? "▲ " : "▼ ") + number.format(Math.abs(change)) + "% que antes";

			card.append(el("span", {class: change > 0 ? "up" : change < 0 ? "down" : ""}, text));
		}

		return card;
	}

	/*=============================================
	Sales and profit over time, on the same axis
	=============================================*/

	function niceStep(range){

		var base = Math.pow(10, Math.floor(Math.log10(range / 4)));

		return [1, 2, 2.5, 5, 10].map(function(n){ return n * base; }).find(function(step){ return range / step <= 4; });
	}

	function trend(points){

		var series = [["ventas", "Ventas", "var(--sales)"], ["utilidad", "Utilidad", "var(--profit)"]];
		var legend = el("div", {class: "report-legend"});

		series.forEach(function(s){ legend.append(el("span", {}, el("i", {class: "report-key", style: "background:" + s[2]}), s[1])); });

		var plot = el("div", {class: "report-plot"});
		var rows = el("tbody");

		points.forEach(function(p){ rows.append(el("tr", {}, el("td", {}, day(p.x, true)), el("td", {}, money(p.ventas)), el("td", {}, money(p.utilidad)))); });

		var table = el("details", {}, el("summary", {}, "Ver en tabla"), el("div", {class: "report-table"}, el("table", {},
			el("thead", {}, el("tr", {}, el("th", {}, "Fecha"), el("th", {}, "Ventas"), el("th", {}, "Utilidad"))), rows)));

		redraw = function(){ draw(plot, points, series); };

		return el("div", {class: "report-card mb-3"}, el("h3", {}, "Ventas y utilidad"), legend, plot, table);
	}

	function draw(plot, points, series){

		var width = plot.clientWidth, height = plot.clientHeight;

		if(!width){ return; }

		var left = 52, right = 12, top = 10, bottom = 24;
		var values = points.reduce(function(all, p){ return all.concat(p.ventas, p.utilidad); }, [0]);
		var low = Math.min.apply(null, values), high = Math.max.apply(null, values);

		if(low === high){ high = low + 1; }

		var step = niceStep(high - low);

		low = Math.floor(low / step) * step;
		high = Math.ceil(high / step) * step;

		var x = function(i){ return left + (width - left - right) * i / (points.length - 1); };
		var y = function(v){ return top + (height - top - bottom) * (high - v) / (high - low); };

		var svg = el("svg", {viewBox: "0 0 " + width + " " + height, tabindex: "0", role: "img", "aria-label": "Ventas y utilidad por fecha. Use las flechas para recorrerlas, o la tabla."});

		for(var v = low; v <= high + step / 2; v += step){

			var label = el("text", {x: left - 8, y: y(v) + 4, "text-anchor": "end"}, compact.format(Math.abs(v) < step / 2 ? 0 : v));

			svg.append(el("line", {x1: left, x2: width - right, y1: y(v), y2: y(v), stroke: "var(--line)"}), label);
		}

		var every = Math.ceil(points.length / Math.max(2, Math.floor((width - left) / 80)));

		points.forEach(function(p, i){

			if(i % every === 0){ svg.append(el("text", {x: x(i), y: height - 6, "text-anchor": i === 0 ? "start" : x(i) > width - 40 ? "end" : "middle"}, day(p.x))); }
		});

		series.forEach(function(s){

			var path = points.map(function(p, i){ return (i ? "L" : "M") + x(i).toFixed(1) + " " + y(p[s[0]]).toFixed(1); }).join("");

			svg.append(
				el("path", {d: path + "L" + x(points.length - 1) + " " + y(0) + "L" + left + " " + y(0) + "Z", fill: s[2], "fill-opacity": .1}),
				el("path", {d: path, fill: "none", stroke: s[2], "stroke-width": 2, "stroke-linejoin": "round", "stroke-linecap": "round"})
			);
		});

		var guide = el("line", {y1: top, y2: height - bottom, stroke: "var(--ink-2)", visibility: "hidden"});
		var dots = series.map(function(s){ return el("circle", {r: 4, fill: s[2], stroke: "var(--surface)", "stroke-width": 2, visibility: "hidden"}); });
		var tip = el("div", {class: "report-tip", hidden: ""});
		var current = points.length - 1;

		svg.append.apply(svg, [guide].concat(dots));

		function show(i){

			current = Math.max(0, Math.min(points.length - 1, i));

			var p = points[current];

			guide.setAttribute("x1", x(current));
			guide.setAttribute("x2", x(current));
			tip.replaceChildren(el("small", {}, day(p.x, true)));

			series.forEach(function(s, n){

				dots[n].setAttribute("cx", x(current));
				dots[n].setAttribute("cy", y(p[s[0]]));
				tip.append(el("div", {}, el("i", {class: "report-key", style: "background:" + s[2]}), el("strong", {}, money(p[s[0]])), " " + s[1]));
			});

			[guide].concat(dots).forEach(function(node){ node.setAttribute("visibility", "visible"); });
			tip.hidden = false;
			tip.style.left = (x(current) + tip.offsetWidth + 16 > width ? x(current) - tip.offsetWidth - 12 : x(current) + 12) + "px";
		}

		function hide(){

			[guide].concat(dots).forEach(function(node){ node.setAttribute("visibility", "hidden"); });
			tip.hidden = true;
		}

		svg.addEventListener("pointermove", function(event){ show(Math.round((event.clientX - svg.getBoundingClientRect().left - left) / (width - left - right) * (points.length - 1))); });
		svg.addEventListener("pointerleave", hide);
		svg.addEventListener("focus", function(){ show(current); });
		svg.addEventListener("blur", hide);
		svg.addEventListener("keydown", function(event){

			var move = {ArrowLeft: -1, ArrowRight: 1}[event.key];

			if(move){ event.preventDefault(); show(current + move); }
		});

		plot.replaceChildren(svg, tip);
	}

	/*=============================================
	Rankings: one bar and one amount per name
	=============================================*/

	function ranking(title, note, rows, color, detail){

		var card = el("div", {class: "report-card"}, el("h3", {}, title), el("span", {class: "report-note"}, note));
		var top = Math.max.apply(null, rows.map(function(row){ return row.valor; }).concat(0.01));

		if(!rows.length){ card.append(el("p", {class: "report-note mb-0"}, "Sin ventas en estas fechas.")); }

		rows.forEach(function(row){

			var bar = el("div", {class: "report-bar", style: "background:" + color + ";width:" + Math.max(0, row.valor / top * 100) + "%"});

			card.append(el("div", {class: "report-row", title: row.nombre + ": " + detail(row)},
				el("div", {}, el("span", {}, row.nombre || "Sin nombre"), el("span", {}, money(row.valor))), bar));
		});

		return card;
	}

	function render(data){

		var k = data.kpis;
		var percent = function(value){ return number.format(value) + "%"; };
		var count = function(value){ return number.format(value); };
		var sold = function(row){ return "vendió " + money(row.ventas); };

		dates.textContent = (data.desde === data.hasta ? day(data.desde, true) : day(data.desde, true) + " a " + day(data.hasta, true)) + ". Valores sin IVA, menos las notas de crédito.";
		redraw = null;

		var nodes = [
			el("div", {class: "report-grid report-kpis"},
				kpi("Ventas", k.ventas, money), kpi("Utilidad bruta", k.bruta, money), kpi("Utilidad neta", k.neta, money),
				kpi("Margen bruto", k.margen, percent), kpi("Órdenes", k.ordenes, count), kpi("Venta promedio", k.ticket, money)),
			el("div", {class: "report-grid report-kpis"},
				kpi("Gastos", k.gastos, money, true), kpi("Compras", k.compras, money, true),
				kpi("Unidades vendidas", k.unidades, count, true), kpi("Clientes nuevos", k.clientes, count, true))
		];

		if(data.sin_costo > 0){

			nodes.push(el("p", {class: "report-note"}, "⚠ " + count(data.sin_costo) + " líneas vendidas no tienen costo registrado: su utilidad aparece más alta de lo real. Registre la compra del producto con su costo."));
		}

		if(data.tendencia.length > 1){ nodes.push(trend(data.tendencia)); }

		var pairs = el("div", {class: "report-grid report-pairs"},
			ranking("Productos que más ganan", "Utilidad bruta por producto", data.productos, "var(--profit)", sold),
			ranking("Mejores clientes", "Ventas, sin contar al consumidor final", data.clientes, "var(--sales)", sold),
			ranking("Cómo pagan", "Total cobrado, con IVA", data.metodos, "var(--sales)", function(row){ return count(row.ordenes) + " órdenes"; }));

		if(data.sucursales.length){ pairs.append(ranking("Utilidad por sucursal", "Utilidad bruta, antes de notas de crédito", data.sucursales, "var(--profit)", sold)); }

		nodes.push(pairs);
		body.replaceChildren.apply(body, nodes);

		if(redraw){ redraw(); }
	}

	function load(){

		var range = form.period.value === "rango";

		form.querySelector(".report-range").hidden = !range;

		// Also when the dates are incomplete: the old numbers must not come back
		if(request){ request.abort(); request = null; }

		body.classList.remove("loading");

		if(range && !(form.from.value && form.to.value && form.from.value <= form.to.value)){

			dates.textContent = "Elija la fecha inicial y la final.";
			return;
		}

		var mine = request = new AbortController();

		body.classList.add("loading");

		fetch("/ajax/report.ajax.php?" + new URLSearchParams(new FormData(form)), {signal: mine.signal})
			.then(function(response){ if(!response.ok){ throw new Error(response.status); } return response.json(); })
			.then(function(data){ if(mine === request){ render(data); } })
			.catch(function(error){ if(error.name !== "AbortError"){ body.replaceChildren(); dates.textContent = "No se pudo calcular el informe. Recargue la página e intente de nuevo."; } })
			.finally(function(){ if(mine === request){ body.classList.remove("loading"); } });
	}

	form.addEventListener("change", load);
	form.addEventListener("submit", function(event){ event.preventDefault(); load(); });
	new ResizeObserver(function(){ if(redraw){ redraw(); } }).observe(body);

	load();

})();
