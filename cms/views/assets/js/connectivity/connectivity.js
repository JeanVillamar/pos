/*=============================================
SRI connectivity notice: polls the cached server-side probe and shows a
bootstrap alert for every role while the SRI is unreachable.
=============================================*/

(function(){

  var box = document.getElementById("sriConnectivity");

  if(!box || !window.fetch){
    return;
  }

  function render(data){

    if(data && data.configured !== false && data.online === false){

      var alert = document.createElement("div");
      alert.className = "alert alert-warning rounded m-3 sriOffline";
      alert.setAttribute("role", "alert");
      alert.textContent = data.message || "";
      box.replaceChildren(alert);

    }else{

      box.replaceChildren();
    }
  }

  function check(){

    fetch("/ajax/connectivity.ajax.php", {credentials: "same-origin", cache: "no-store"})
      .then(function(response){ return response.ok ? response.json() : null; })
      .then(function(data){ if(data){ render(data); } })
      .catch(function(){ /* the CMS itself is unreachable: keep the last state */ });
  }

  check();
  setInterval(check, 60000);

})();
