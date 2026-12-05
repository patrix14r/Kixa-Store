// ==========================================================================
// TIENDA KIXA - BANNER DEL CATÁLOGO (CATALOGO-BANNER.JS)
// Rota los slides del banner con fade cada 5 s
// ==========================================================================

(() => {
    const banner = document.getElementById("banner-catalogo");
    if (!banner) return;

    const slides = [...banner.querySelectorAll("[data-banner-slide]")];
    if (slides.length < 2) return;

    const INTERVALO = 5000;
    let actual = 0;
    let temporizador = null;

    // Precarga las imágenes para un fade sin huecos
    const precargar = () => banner.querySelectorAll('img[loading="lazy"]').forEach((img) => (img.loading = "eager"));
    if (document.readyState === "complete") precargar();
    else window.addEventListener("load", precargar, { once: true });

    // Muestra un slide y oculta los demás
    const mostrar = (indice) => {
        actual = indice;
        slides.forEach((slide, i) => {
            const visible = i === actual;
            slide.classList.toggle("opacity-100", visible);
            slide.classList.toggle("opacity-0", !visible);
            slide.inert = !visible;
            if (visible) slide.removeAttribute("aria-hidden");
            else slide.setAttribute("aria-hidden", "true");
        });
    };

    // Avanza solo con la pestaña visible
    const iniciar = () => {
        clearInterval(temporizador);
        if (!document.hidden) temporizador = setInterval(() => mostrar((actual + 1) % slides.length), INTERVALO);
    };

    document.addEventListener("visibilitychange", iniciar);
    iniciar();
})();
