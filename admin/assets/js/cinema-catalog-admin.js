(function(){
  function syncTypeHints(){
    document.querySelectorAll('[data-cinema-source-url]').forEach(function(input){
      input.addEventListener('input', function(){
        var value = input.value.toLowerCase();
        var type = input.closest('form') && input.closest('form').querySelector('select[name="type"]');
        if (!type) return;
        if (value.indexOf('.m3u8') !== -1) type.value = 'm3u8';
        else if (value.indexOf('.mp4') !== -1) type.value = 'mp4';
        else if (value.indexOf('.mpd') !== -1) type.value = 'dash';
      });
    });
  }
  document.addEventListener('DOMContentLoaded', syncTypeHints);
})();
