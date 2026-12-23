<?php
/** Filter bar + dynamic vehicle cards. Elementor widget "LS Inventory" and shortcode [lsif_inventory]. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** First meta field whose name matches, so cards work without any setup. */
function lsif_find_field( $post_type, $pattern ) {
	$found = array_values( preg_grep( $pattern, lsif_sources( $post_type ) ) );
	return $found ? $found[0] : '';
}

function lsif_first( $post_id, $source ) {
	$values = '' === $source ? array() : lsif_values( $post_id, $source );
	return $values ? $values[0] : '';
}

function lsif_inventory( $atts = array() ) {
	$a = shortcode_atts( array(
		'filter'  => 'yes',
		'cards'   => 'yes',
		'selector' => '',
		'columns' => 3,
		'limit'   => -1,
		'button'  => 'View Details',
		'range'   => '',
		'year'    => '',
		'price'   => '',
	), $atts );

	// Filter only: it then controls the grid already on the page.
	if ( 'yes' !== $a['cards'] ) {
		if ( 'yes' !== $a['filter'] ) {
			return '';
		}
		$selector = $a['selector'] ? $a['selector'] : lsif_config()['selector'];
		return do_shortcode( '[lsif_filters selector="' . esc_attr( $selector ) . '"]' );
	}

	$type = lsif_config()['post_type'];
	foreach ( array( 'range' => '/range/i', 'year' => '/year/i', 'price' => '/price/i' ) as $key => $pattern ) {
		if ( '' === $a[ $key ] ) {
			$a[ $key ] = lsif_find_field( $type, $pattern );
		} elseif ( 'title' !== $a[ $key ] && ! preg_match( '/^(meta|tax):/', $a[ $key ] ) ) {
			$a[ $key ] = 'meta:' . $a[ $key ];
		}
	}

	// The lsif pre_get_posts hook narrows this query to the visitor's choices.
	$query = new WP_Query( array(
		'post_type'      => $type,
		'post_status'    => 'publish',
		'posts_per_page' => (int) $a['limit'] ? (int) $a['limit'] : -1,
	) );

	wp_enqueue_style( 'dashicons' );
	ob_start();
	if ( 'yes' === $a['filter'] ) {
		echo do_shortcode( '[lsif_filters selector=".lsif-grid"]' );
	}
	?>
	<style>
	.lsif-grid{display:grid;grid-template-columns:repeat(var(--lsif-cols),minmax(0,1fr));gap:20px}
	.lsif ~ .lsif-grid{margin-top:32px}
	.lsif-card{border:1px solid #ddd;border-radius:14px;overflow:hidden;background:#fff;box-shadow:0 4px 18px rgba(0,0,0,.05)}
	.lsif-card img{display:block;width:100%;height:auto;aspect-ratio:5/3;object-fit:cover}
	.lsif-body{padding:16px}
	.lsif-meta{display:flex;flex-wrap:wrap;gap:16px;font-size:13px}
	.lsif-meta .dashicons{color:#cbac5c;font-size:17px;width:17px;height:17px;margin-right:6px}
	.lsif-card h3{font-size:22px;margin:14px 0;color:#000}
	.lsif-price{font-size:22px;font-weight:700;color:#000;margin-bottom:18px}
	.lsif-button{display:inline-block;padding:12px 30px;border:1px solid #000;border-radius:10px;color:#000;font-weight:600;text-transform:uppercase;font-size:14px}
	@media(max-width:900px){.lsif-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
	@media(max-width:600px){.lsif-grid{grid-template-columns:minmax(0,1fr)}}
	</style>
	<div class="lsif-grid" style="--lsif-cols:<?php echo (int) max( 1, min( 6, (int) $a['columns'] ) ); ?>">
		<?php if ( ! $query->posts ) : ?>
			<p>No vehicles found.</p>
		<?php endif; ?>
		<?php
		foreach ( $query->posts as $post ) :
			$range = lsif_first( $post->ID, $a['range'] );
			$year  = lsif_first( $post->ID, $a['year'] );
			$price = lsif_first( $post->ID, $a['price'] );
			$link  = get_permalink( $post );
			?>
			<article class="lsif-card">
				<?php if ( has_post_thumbnail( $post ) ) : ?>
					<a href="<?php echo esc_url( $link ); ?>"><?php echo get_the_post_thumbnail( $post, 'large' ); ?></a>
				<?php endif; ?>
				<div class="lsif-body">
					<div class="lsif-meta">
						<?php if ( '' !== $range ) : ?>
							<span><span class="dashicons dashicons-performance"></span><?php echo esc_html( is_numeric( $range ) ? 'Up to ' . $range . ' miles' : $range ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $year ) : ?>
							<span><span class="dashicons dashicons-calendar-alt"></span><?php echo esc_html( $year ); ?></span>
						<?php endif; ?>
					</div>
					<h3><?php echo esc_html( get_the_title( $post ) ); ?></h3>
					<?php if ( '' !== $price ) : ?>
						<div class="lsif-price"><?php echo esc_html( lsif_label( array( 'source' => 'price', 'type' => 'select' ), $price ) ); ?></div>
					<?php endif; ?>
					<a class="lsif-button" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $a['button'] ); ?> &rarr;</a>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'lsif_inventory', 'lsif_inventory' );

add_action( 'elementor/widgets/register', function ( $manager ) {
	require_once __DIR__ . '/widget.php';
	$manager->register( new LSIF_Widget() );
} );
