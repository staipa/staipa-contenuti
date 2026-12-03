(function(){
  function pad2(n){ return (n < 10 ? '0' : '') + n; }

  function formatCountdown(totalSeconds, fmt){
    var s = Math.max(0, Math.floor(totalSeconds));
    var days = Math.floor(s / 86400); s -= days * 86400;
    var hours = Math.floor(s / 3600); s -= hours * 3600;
    var mins = Math.floor(s / 60); s -= mins * 60;
    var secs = s;

    // Default: "%D giorni %H:%M:%S"
    var out = fmt || '%D giorni %H:%M:%S';
    out = out.replace(/%D/g, String(days));
    out = out.replace(/%H/g, pad2(hours));
    out = out.replace(/%M/g, pad2(mins));
    out = out.replace(/%S/g, pad2(secs));
    return out;
  }

  function parseISO(iso){
    // ISO 8601 like 2026-02-20T10:00:00+01:00
    var t = Date.parse(iso);
    return isNaN(t) ? null : t;
  }

  function tick(container){
    var targetIso = container.getAttribute('data-target');
    var fmt = container.getAttribute('data-format') || '%D giorni %H:%M:%S';
    var state = container.getAttribute('data-state') || 'auto';

    var t = parseISO(targetIso);
    if (!t) return;

    var now = Date.now();
    var diff = Math.floor((t - now) / 1000);

    // Pagina in cache aperta prima dell'ora: allo zero la ricarica una volta, senza cache, per mostrare il contenuto

    if (diff <= 0 && state === 'before' && !container.__strReloaded){

      container.__strReloaded = true;

      var key = 'str-reload-' + targetIso;

      try { if (sessionStorage.getItem(key)) { return; } sessionStorage.setItem(key, '1'); } catch(e) {}

      var u = new URL(location.href); u.searchParams.set('str', String(Date.now())); location.replace(u.toString());

      return;

    }

    

    // Update all countdown nodes inside container
    var cds = container.querySelectorAll('.str-countdown');
    cds.forEach(function(node){
      node.textContent = formatCountdown(diff, node.getAttribute('data-format') || fmt);
    });

    // If in "auto" mode, switch before/after display when diff <= 0
    if (state === 'auto'){
      var before = container.querySelector('.str-before');
      var after  = container.querySelector('.str-after');
      if (diff <= 0){
        if (before) before.style.display = 'none';
        if (after)  after.style.display  = '';
      } else {
        if (before) before.style.display = '';
        if (after)  after.style.display  = 'none';
      }
    }
  }

  function boot(){
    var nodes = document.querySelectorAll('.staipa-timed-reveal[data-target]');
    if (!nodes.length) return;

    // First tick immediately
    nodes.forEach(function(n){ tick(n); });

    // Then keep ticking
    window.setInterval(function(){
      nodes.forEach(function(n){ tick(n); });
    }, 1000);
  }

  if (document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
