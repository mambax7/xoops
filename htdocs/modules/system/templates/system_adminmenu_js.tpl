<{* Administration menu — shared Block Edits toggle, framework independent.

   Themes reveal the per-block edit buttons in three different ways:
     - nothing hides them, so they start visible and clearing the inline style is enough
     - a stylesheet rule hides .toolbar-block-edit outright
     - a stylesheet shows them only under an ancestor .toolbar-edit-on
   So the state is read from what is actually on screen rather than from a flag or a
   class, which keeps the first click meaningful whichever way the theme starts.
   For a theme to adopt this, its block template only needs the toolbar-block-edit class.
*}>
<script>
    if (typeof window.xoToggleBlockEdits !== 'function') {
        window.xoToggleBlockEdits = function () {
            var els = document.querySelectorAll('.toolbar-block-edit');
            if (!els.length) { return; }
            var show = window.getComputedStyle(els[0]).display === 'none';
            document.body.classList.toggle('toolbar-edit-on', show);
            els.forEach(function (el) { el.style.display = show ? '' : 'none'; });
            // A stylesheet rule can still win over an empty inline value.
            if (show && window.getComputedStyle(els[0]).display === 'none') {
                els.forEach(function (el) { el.style.display = 'inline-block'; });
            }
        };
    }
</script>
