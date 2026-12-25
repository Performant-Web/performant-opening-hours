<?php
/**
 * Test-only classic (non-block) theme for render.spec.ts: the loop and nothing else.
 *
 * @package Performant\OpeningHours
 */

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head><?php wp_head(); ?></head>
<body>
<?php
while ( have_posts() ) {
	the_post();
	the_content();
}
wp_footer();
?>
</body>
</html>
