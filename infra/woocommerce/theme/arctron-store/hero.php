<?php

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<section class="store-hero" aria-labelledby="store-hero-title">
    <div class="store-hero-copy">
        <h1 id="store-hero-title">Seu setup,<br>sem excesso.</h1>
        <p>Acessórios que deixam a mesa mais prática, do primeiro cabo ao suporte do celular.</p>
        <a class="store-primary" href="#produtos">Ver catálogo <span aria-hidden="true">→</span></a>
    </div>
    <div class="store-hero-media">
        <img class="store-hero-image"
             src="<?php echo esc_url(get_theme_file_uri('assets/setup.webp')); ?>"
             alt="Cabo USB-C trançado e suporte grafite sobre uma mesa de madeira"
             width="1536" height="1024" fetchpriority="high">
    </div>
</section>
