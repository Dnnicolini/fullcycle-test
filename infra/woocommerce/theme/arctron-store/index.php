<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

get_header();
?>
<main id="conteudo" class="store-wrap store-main store-page">
    <?php if (have_posts()) : ?>
        <?php while (have_posts()) : the_post(); ?>
            <article <?php post_class(); ?>>
                <h1><?php the_title(); ?></h1>
                <?php the_content(); ?>
            </article>
        <?php endwhile; ?>
        <?php the_posts_pagination(); ?>
    <?php else : ?>
        <h1>Página não encontrada</h1>
        <a class="store-primary" href="<?php echo esc_url(home_url('/')); ?>">Voltar à loja</a>
    <?php endif; ?>
</main>
<?php get_footer(); ?>
