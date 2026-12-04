{{-- Tarjeta de cristal de login y registro --}}
@props(['titulo', 'subtitulo', 'ancho' => 'max-w-[420px]'])

<section class="relative isolate flex min-h-[calc(100vh_-_34px)] items-center overflow-hidden bg-noche pt-[calc(var(--spacing-navbar)_+_56px)] pb-14 max-escritorio:min-h-screen max-escritorio:pt-[92px] max-escritorio:pb-8">
    {{-- Fondo: Neymar bajo el header, sin cortes --}}
    <img src="{{ asset('images/ui/backgrounds/neylogin.webp') }}" alt="" aria-hidden="true" fetchpriority="high" decoding="async"
         class="absolute top-navbar left-0 -z-20 h-[calc(100%_-_var(--spacing-navbar))] w-full object-cover object-[28%_top] saturate-[0.75] brightness-100 max-escritorio:top-[60px] max-escritorio:h-[calc(100%_-_60px)] lg:left-0 lg:w-full lg:object-contain lg:object-left">
    <div aria-hidden="true" class="absolute inset-0 -z-10 bg-black/70 lg:bg-transparent lg:bg-linear-to-r lg:from-black/15 lg:via-black/40 lg:to-zinc-950/90"></div>

    {{-- Contenedor centrado; tarjeta al centro-derecha --}}
    <div class="mx-auto flex w-full max-w-5xl justify-center px-6 max-[460px]:px-4 lg:justify-end">
        <div {{ $attributes->class([
            "w-full $ancho rounded-[24px] bg-zinc-950/70 backdrop-blur-md border border-white/15 px-8 py-10 text-white shadow-[0_24px_60px_rgba(0,0,0,0.55)] max-[460px]:px-5 max-[460px]:py-8",
            '[&_.auth-campo]:mb-4 [&_.auth-campo_label]:mb-1.5 [&_.auth-campo_label]:block [&_.auth-campo_label]:pl-1 [&_.auth-campo_label]:text-[13px] [&_.auth-campo_label]:font-medium [&_.auth-campo_label]:text-zinc-300 [&_.auth-campo_label_small]:font-normal [&_.auth-campo_label_small]:text-zinc-500',
            '[&_.auth-campo_input]:w-full [&_.auth-campo_input]:rounded-lg [&_.auth-campo_input]:border [&_.auth-campo_input]:border-zinc-700/80 [&_.auth-campo_input]:bg-zinc-900/75 [&_.auth-campo_input]:px-5 [&_.auth-campo_input]:py-3 [&_.auth-campo_input]:text-[14px] [&_.auth-campo_input]:text-white [&_.auth-campo_input]:outline-none [&_.auth-campo_input]:transition-[border-color,background-color,box-shadow] [&_.auth-campo_input]:duration-200 [&_.auth-campo_input::placeholder]:text-zinc-500',
            '[&_.auth-campo_input:focus]:border-white [&_.auth-campo_input:focus]:shadow-[0_0_0_3px_rgba(255,255,255,0.12)]',
            '[&_.auth-campo_input.input-invalido]:border-red-400/80 [&_.auth-campo_input.input-invalido]:shadow-[0_0_0_3px_rgba(248,113,113,0.15)] [&_.auth-error]:pl-1 [&_.auth-error]:text-red-300',
        ]) }}>
            <div class="mb-8 text-center">
                <img src="{{ asset('images/ui/web.jpg') }}" alt="KixaStore" class="mx-auto mb-4 block size-12 object-contain [filter:url(#kx-logo-blanco)]">
                <h1 class="text-[26px] font-bold tracking-[-0.03em] text-white">{{ $titulo }}</h1>
                <p class="mt-1.5 text-[14px] text-zinc-400">{{ $subtitulo }}</p>
            </div>

            {{ $slot }}
        </div>
    </div>
</section>
