// ==========================================================================
// TIENDA KIXA - BANNER DEL CATÁLOGO (CATALOGO-BANNER.JS)
// Rota los slides del banner con fade cada 5 s
// ==========================================================================

(() => {
    const banner = document.getElementById("banner-catalogo");
    if (!banner) return;

    const slides = [...banner.querySelectorAll("[data-banner-slide]")];
    const reducir = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (slides.length < 2 || reducir) return;

    const INTERVALO = 5000;
    let actual = 0;
    let temporizador = null;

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
