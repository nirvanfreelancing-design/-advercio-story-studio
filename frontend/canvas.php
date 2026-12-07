<?php
/**
 * Full-width canvas template for stories.
 *
 * Keeps the theme header and footer (classic or block themes) but removes the
 * theme's content container so stories can use the full viewport width.
 *
 * @package Advercio\StoryStudio
 */

defined( 'ABSPATH' ) || exit;

$advercio_ss_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

if ( $advercio_ss_block_theme ) : ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'ass-canvas' ); ?>>
	<?php wp_body_open(); ?>
	<div class="wp-site-blocks">
	<?php block_template_part( 'header' ); ?>
	<?php
else :
	get_header();
endif;
?>
<main id="ass-main" class="ass-canvas-main">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'ass-canvas-article' ); ?>>
			<?php the_content(); ?>
		</article>
		<?php
	endwhile;
	?>
</main>
<?php
if ( $advercio_ss_block_theme ) :
	block_template_part( 'footer' );
	?>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
else :
	get_footer();
endif;
