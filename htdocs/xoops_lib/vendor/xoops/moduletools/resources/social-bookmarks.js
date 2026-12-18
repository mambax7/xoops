if(!window.mtoolsCopy){window.mtoolsCopy=1;
    document.addEventListener("click", function (event) {
        const link = event.target.closest && event.target.closest("[data-mtools-copy]");
        if (!link || !navigator.clipboard || !navigator.clipboard.writeText) return;
        event.preventDefault();
        const url = link.getAttribute("data-mtools-copy");
        navigator.clipboard.writeText(url).catch(function () {
            window.prompt(link.title, url);
        });
    });
}
