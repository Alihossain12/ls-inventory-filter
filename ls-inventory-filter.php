<?php
/**
 * Plugin Name: LS Inventory Filter Builder
 * Description: Build your own inventory filters for JetEngine (Crocoblock) post types. Shortcode: [lsif_filters]
 * Version: 1.6.3
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LSIF_OPTION = 'lsif_config';

function lsif_types() {
	return array(
		'select'   => 'Dropdown',
		'checkbox' => 'Checkboxes',
		'range'    => 'Min - Max range',
		'upto'     => 'Up to (maximum)',
	);
}

/* ---------- Defaults and detection ---------- */

function lsif_post_types() {
	return get_post_types( array( 'public' => true ), 'objects' );
}

function lsif_guess_post_type() {
	$custom = array_values( get_post_types( array( 'public' => true, '_builtin' => false ) ) );
	$custom = array_values( array_diff( $custom, array( 'elementor_library', 'e-landing-page', 'jet-engine', 'jet-theme-core', 'jet-popup', 'jet-menu' ) ) );
	foreach ( $custom as $type ) {
		if ( preg_match( '/vehicle|inventory|car|tesla|auto/i', $type ) ) {
			return $type;
		}
	}
	return $custom ? $custom[0] : 'post';
}

function lsif_sources( $post_type ) {
	global $wpdb;
	$keys = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT m.meta_key FROM {$wpdb->postmeta} m
		 INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
		 WHERE p.post_type = %s AND m.meta_key NOT LIKE %s
		 ORDER BY m.meta_key LIMIT 200",
		$post_type,
		$wpdb->esc_like( '_' ) . '%'
	) );
	$sources = array();
	foreach ( get_object_taxonomies( $post_type ) as $tax ) {
		$sources[] = 'tax:' . $tax;
	}
	foreach ( $keys as $key ) {
		$sources[] = 'meta:' . $key;
	}
	$sources[] = 'title';
	return $sources;
}

function lsif_default_config() {
	$post_type = lsif_guess_post_type();
	$sources   = lsif_sources( $post_type );
	$wanted    = array(
		array( 'Model', 'select', '/model/i', '', 'meta:model' ),
		array( 'Year', 'select', '/year/i', '', 'meta:year' ),
		array( 'Mileage', 'upto', '/mileage|odometer/i', '', 'meta:mileage' ),
		array( 'Price', 'select', '/price/i', '', 'meta:price' ),
	);
	$filters = array();
	foreach ( $wanted as $w ) {
		$match     = array_values( preg_grep( $w[2], $sources ) );
		$filters[] = array(
			'label'  => $w[0],
			'type'   => $w[1],
			'source' => $match ? $match[0] : $w[4],
			'steps'  => $w[3],
		);
	}
	return array(
		'post_type' => $post_type,
		'selector'  => '.jet-listing-grid',
		'ajax'      => 1,
		'filters'   => $filters,
	);
}

function lsif_config() {
	$saved = get_option( LSIF_OPTION );
	return is_array( $saved ) ? $saved : lsif_default_config();
}

// One-time update for older saved settings: list the real prices from the posts.
add_action( 'init', function () {
	if ( get_option( 'lsif_price_dynamic' ) ) {
		return;
	}
	$saved = get_option( LSIF_OPTION );
	if ( is_array( $saved ) && ! empty( $saved['filters'] ) ) {
		foreach ( $saved['filters'] as $i => $f ) {
			if ( false !== stripos( $f['source'], 'price' ) ) {
				$saved['filters'][ $i ]['type']  = 'select';
				$saved['filters'][ $i ]['steps'] = '';
			}
		}
		update_option( LSIF_OPTION, $saved );
	}
	update_option( 'lsif_price_dynamic', 1 );
} );

// One-time update: drop the old fixed Mileage steps so the list follows the posts.
add_action( 'init', function () {
	if ( get_option( 'lsif_mileage_dynamic' ) ) {
		return;
	}
	$saved = get_option( LSIF_OPTION );
	if ( is_array( $saved ) && ! empty( $saved['filters'] ) ) {
		foreach ( $saved['filters'] as $i => $f ) {
			if ( preg_match( '/mileage|odometer/i', $f['source'] ) ) {
				$saved['filters'][ $i ]['type']  = 'upto';
				$saved['filters'][ $i ]['steps'] = '';
			}
		}
		update_option( LSIF_OPTION, $saved );
	}
	update_option( 'lsif_mileage_dynamic', 1 );
} );

/* ---------- Data ---------- */

function lsif_param( $filter ) {
	return 'lsif_' . sanitize_key( str_replace( ':', '_', $filter['source'] ) );
}

function lsif_number( $value ) {
	$value = str_replace( ',', '', (string) $value );
	if ( ! preg_match( '/(\d+(?:\.\d+)?)\s*(k\b)?/i', $value, $m ) ) {
		return null;
	}
	return (float) $m[1] * ( empty( $m[2] ) ? 1 : 1000 );
}

function lsif_values( $post_id, $source ) {
	if ( 'title' === $source ) {
		$values = array( get_post_field( 'post_title', $post_id ) );
	} elseif ( 0 === strpos( $source, 'tax:' ) ) {
		$terms  = get_the_terms( $post_id, substr( $source, 4 ) );
		$values = is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();
	} else {
		$raw    = get_post_meta( $post_id, preg_replace( '/^meta:/', '', $source ), true );
		$values = array();
		foreach ( (array) $raw as $k => $v ) {
			// JetEngine checkbox fields are stored as value => "true"/"false".
			if ( 'true' === $v || 'false' === $v ) {
				if ( 'true' === $v ) {
					$values[] = $k;
				}
			} elseif ( is_scalar( $v ) ) {
				$values[] = $v;
			}
		}
	}
	return array_values( array_filter( array_map( 'trim', array_map( 'strval', $values ) ), 'strlen' ) );
}

function lsif_all_ids( $post_type ) {
	static $cache = array();
	if ( ! isset( $cache[ $post_type ] ) ) {
		$cache[ $post_type ] = get_posts( array(
			'post_type'        => $post_type,
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'lsif_skip'        => true,
			'suppress_filters' => false,
		) );
		update_meta_cache( 'post', $cache[ $post_type ] );
		update_object_term_cache( $cache[ $post_type ], $post_type );
	}
	return $cache[ $post_type ];
}

/** Returns the visitor's choices, keyed by filter index. */
function lsif_request() {
	$active = array();
	$config = lsif_config();
	foreach ( $config['filters'] as $i => $filter ) {
		$p = lsif_param( $filter );
		if ( 'range' === $filter['type'] ) {
			$min = isset( $_GET[ $p . '_min' ] ) && is_scalar( $_GET[ $p . '_min' ] ) ? lsif_number( sanitize_text_field( wp_unslash( $_GET[ $p . '_min' ] ) ) ) : null;
			$max = isset( $_GET[ $p . '_max' ] ) && is_scalar( $_GET[ $p . '_max' ] ) ? lsif_number( sanitize_text_field( wp_unslash( $_GET[ $p . '_max' ] ) ) ) : null;
			if ( null !== $min || null !== $max ) {
				$active[ $i ] = array( 'min' => $min, 'max' => $max );
			}
			continue;
		}
		if ( ! isset( $_GET[ $p ] ) ) {
			continue;
		}
		$values = array_filter( (array) map_deep( wp_unslash( $_GET[ $p ] ), 'sanitize_text_field' ), 'is_string' );
		$values = array_values( array_filter( $values, 'strlen' ) );
		if ( $values ) {
			$active[ $i ] = $values;
		}
	}
	return $active;
}

function lsif_matching_ids( $active ) {
	$config  = lsif_config();
	$matched = array();
	foreach ( lsif_all_ids( $config['post_type'] ) as $id ) {
		foreach ( $active as $i => $choice ) {
			$filter = $config['filters'][ $i ];
			$values = lsif_values( $id, $filter['source'] );
			$ok     = false;
			foreach ( $values as $value ) {
				if ( 'range' === $filter['type'] || 'upto' === $filter['type'] ) {
					$n   = lsif_number( $value );
					$min = 'range' === $filter['type'] ? $choice['min'] : null;
					$max = 'range' === $filter['type'] ? $choice['max'] : lsif_number( $choice[0] );
					$ok  = null !== $n && ( null === $min || $n >= $min ) && ( null === $max || $n <= $max );
				} else {
					$ok = in_array( $value, $choice, true );
				}
				if ( $ok ) {
					break;
				}
			}
			if ( ! $ok ) {
				continue 2;
			}
		}
		$matched[] = $id;
	}
	return $matched;
}

/* ---------- Apply to JetEngine / Elementor / archive queries ---------- */

add_action( 'pre_get_posts', function ( $query ) {
	if ( ( is_admin() && ! wp_doing_ajax() ) || $query->get( 'lsif_skip' ) ) {
		return;
	}
	if ( $query->is_main_query() && $query->is_singular() ) {
		return;
	}
	$config = lsif_config();
	$types  = array_values( (array) $query->get( 'post_type' ) );
	if ( $types !== array( $config['post_type'] ) ) {
		return;
	}
	$active = lsif_request();
	if ( ! $active ) {
		return;
	}
	$ids      = lsif_matching_ids( $active );
	$existing = array_filter( (array) $query->get( 'post__in' ) );
	if ( $existing ) {
		$ids = array_values( array_intersect( $existing, $ids ) );
	}
	$query->set( 'post__in', $ids ? $ids : array( 0 ) );
}, 999 );

/* ---------- Front end ---------- */

function lsif_options( $filter, $post_type ) {
	$options = array();
	foreach ( lsif_all_ids( $post_type ) as $id ) {
		$options = array_merge( $options, lsif_values( $id, $filter['source'] ) );
	}
	$options = array_unique( $options );
	natcasesort( $options );
	if ( preg_match( '/price/i', $filter['source'] ) ) {
		usort( $options, function ( $a, $b ) {
			return lsif_number( $a ) <=> lsif_number( $b );
		} );
	}
	if ( preg_match( '/year/i', $filter['source'] ) ) {
		$options = array_reverse( $options );
	}
	return $options;
}

function lsif_label( $filter, $option ) {
	$is_price = (bool) preg_match( '/price/i', $filter['source'] );
	$number   = lsif_number( $option );
	if ( null !== $number && ( $is_price || 'upto' === $filter['type'] ) ) {
		$option = ( $is_price ? '$' : '' ) . number_format_i18n( $number );
	}
	return 'upto' === $filter['type'] ? 'Up to ' . $option : (string) $option;
}

add_shortcode( 'lsif_filters', function ( $atts ) {
	$config = lsif_config();
	if ( ! empty( $atts['selector'] ) ) {
		$config['selector'] = $atts['selector'];
	}
	$active = lsif_request();
	ob_start();
	lsif_assets();
	$assets = ob_get_clean();
	ob_start();
	?>
	<form class="lsif" method="get" data-selector="<?php echo esc_attr( $config['selector'] ); ?>" data-ajax="<?php echo (int) $config['ajax']; ?>">
		<?php
		// Keep unrelated URL parameters (needed for plain permalinks).
		foreach ( $_GET as $key => $value ) {
			if ( 0 !== strpos( $key, 'lsif_' ) && is_scalar( $value ) ) {
				printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $key ), esc_attr( wp_unslash( $value ) ) );
			}
		}
		foreach ( $config['filters'] as $i => $filter ) :
			$p       = lsif_param( $filter );
			$current = isset( $active[ $i ] ) ? $active[ $i ] : array();
			?>
			<fieldset class="lsif-field">
				<legend><?php echo esc_html( $filter['label'] ); ?></legend>
				<?php if ( 'range' === $filter['type'] ) : ?>
					<div class="lsif-range">
						<?php foreach ( array( 'min' => 'Min', 'max' => 'Max' ) as $side => $text ) : ?>
							<input type="number" min="0" name="<?php echo esc_attr( $p . '_' . $side ); ?>" placeholder="<?php echo esc_attr( $text ); ?>" aria-label="<?php echo esc_attr( $text . ' ' . $filter['label'] ); ?>" value="<?php echo esc_attr( isset( $current[ $side ] ) ? $current[ $side ] : '' ); ?>">
						<?php endforeach; ?>
					</div>
				<?php elseif ( 'checkbox' === $filter['type'] ) : ?>
					<?php foreach ( lsif_options( $filter, $config['post_type'] ) as $option ) : ?>
						<label class="lsif-check"><input type="checkbox" name="<?php echo esc_attr( $p ); ?>[]" value="<?php echo esc_attr( $option ); ?>" <?php checked( in_array( $option, $current, true ) ); ?>> <?php echo esc_html( $option ); ?></label>
					<?php endforeach; ?>
				<?php else : ?>
					<?php
					$upto    = 'upto' === $filter['type'];
					$options = $upto ? array_filter( array_map( 'absint', explode( ',', $filter['steps'] ) ) ) : array();
					if ( $upto && ! $options ) {
						// No fixed steps: use the numbers saved in the posts.
						$options = array_filter( array_map( 'lsif_number', lsif_options( $filter, $config['post_type'] ) ), 'is_float' );
						$options = array_unique( $options );
						sort( $options );
					} elseif ( ! $upto ) {
						$options = lsif_options( $filter, $config['post_type'] );
					}
					?>
					<select name="<?php echo esc_attr( $p ); ?>" aria-label="<?php echo esc_attr( $filter['label'] ); ?>">
						<option value="">Any <?php echo esc_html( $filter['label'] ); ?></option>
						<?php foreach ( $options as $option ) : ?>
							<option value="<?php echo esc_attr( $option ); ?>" <?php selected( isset( $current[0] ) && (string) $option === $current[0] ); ?>>
								<?php echo esc_html( lsif_label( $filter, $option ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			</fieldset>
		<?php endforeach; ?>
		<div class="lsif-actions">
			<button type="submit">Search</button>
			<a class="lsif-reset" href="<?php echo esc_url( strtok( add_query_arg( array() ), '?' ) ); ?>">Reset</a>
		</div>
	</form>
	<?php
	return $assets . trim( preg_replace( '/>\s+</', '><', ob_get_clean() ) );
} );

function lsif_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
	<style>
	.lsif{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end;padding:20px;margin:0!important;border:1px solid #ddd;border-radius:14px;background:#fff}
	.lsif-field{flex:1 1 180px;border:0;margin:0;padding:0;min-width:0}
	.lsif-field legend{font-weight:600;margin-bottom:6px;padding:0;color:#000}
	.lsif select,.lsif input[type=number]{width:100%;height:46px;border:1px solid #ccc;border-radius:10px;padding:0 12px;background:#fff}
	.lsif-range{display:flex;gap:8px}
	.lsif-check{display:inline-block;margin-right:12px}
	.lsif-actions{display:flex;gap:14px;align-items:center}
	.lsif button{height:46px;padding:0 28px;border:0;border-radius:10px;background:#cbac5c;color:#fff;font-weight:600;cursor:pointer}
	.lsif-reset{color:#010b3d;font-weight:600}
	.lsif-loading{opacity:.4;pointer-events:none}
	.elementor-widget:has(.lsif){height:auto!important;min-height:0!important;flex-grow:0!important;padding-bottom:0!important;margin-bottom:0!important}
	.elementor-widget:has(.lsif)>.elementor-widget-container,.elementor-shortcode:has(>.lsif){height:auto!important;min-height:0!important;padding-bottom:0!important;margin-bottom:0!important}
	.e-con:has(>.elementor-widget .lsif),.e-con:has(>.e-con-inner>.elementor-widget .lsif){min-height:0!important;padding-bottom:0!important}
	.e-con>.e-con-inner:has(>.elementor-widget .lsif){padding-bottom:0!important}
	.elementor-shortcode:has(>.lsif)>:not(.lsif):not(.lsif-grid):not(style):not(script),.elementor-widget-container:has(>.lsif)>:not(.lsif):not(.lsif-grid):not(style):not(script){display:none!important}
	</style>
	<script>
	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form.classList.contains('lsif')) return;
		e.preventDefault();
		var params = new URLSearchParams();
		new FormData(form).forEach(function (v, k) { if (v !== '') params.append(k, v); });
		var url = location.pathname + (params.toString() ? '?' + params.toString() : '');
		var grid = document.querySelector(form.dataset.selector);
		if (form.dataset.ajax !== '1' || !grid) { location.href = url; return; }
		grid.classList.add('lsif-loading');
		fetch(url, { credentials: 'same-origin' })
			.then(function (r) { if (!r.ok) throw 0; return r.text(); })
			.then(function (html) {
				var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector(form.dataset.selector);
				if (!fresh) throw 0;
				grid.replaceWith(fresh);
				history.pushState({ lsif: 1 }, '', url);
			})
			.catch(function () { location.href = url; });
	});
	window.addEventListener('popstate', function () { location.reload(); });
	</script>
	<?php
}

/* ---------- Admin builder ---------- */

add_action( 'admin_menu', function () {
	add_menu_page( 'Inventory Filters', 'Inventory Filters', 'manage_options', 'lsif', 'lsif_admin_page', 'dashicons-filter', 58 );
} );

add_action( 'admin_init', function () {
	register_setting( 'lsif', LSIF_OPTION, array( 'sanitize_callback' => 'lsif_sanitize' ) );
} );

function lsif_sanitize( $input ) {
	$clean = array(
		'post_type' => sanitize_key( isset( $input['post_type'] ) ? $input['post_type'] : 'post' ),
		'selector'  => sanitize_text_field( isset( $input['selector'] ) ? $input['selector'] : '' ),
		'ajax'      => empty( $input['ajax'] ) ? 0 : 1,
		'filters'   => array(),
	);
	foreach ( isset( $input['filters'] ) ? (array) $input['filters'] : array() as $f ) {
		$label  = sanitize_text_field( isset( $f['label'] ) ? $f['label'] : '' );
		$source = sanitize_text_field( isset( $f['source'] ) ? $f['source'] : '' );
		if ( '' === $label || '' === $source ) {
			continue;
		}
		if ( 'title' !== $source && ! preg_match( '/^(meta|tax):/', $source ) ) {
			$source = 'meta:' . $source;
		}
		$clean['filters'][] = array(
			'label'  => $label,
			'source' => $source,
			'type'   => isset( $f['type'], lsif_types()[ $f['type'] ] ) ? $f['type'] : 'select',
			'steps'  => preg_replace( '/[^0-9,]/', '', isset( $f['steps'] ) ? $f['steps'] : '' ),
		);
	}
	return $clean;
}

function lsif_row( $i, $f ) {
	$name = LSIF_OPTION . '[filters][' . $i . ']';
	?>
	<tr>
		<td><input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $f['label'] ); ?>"></td>
		<td><input type="text" list="lsif-sources" name="<?php echo esc_attr( $name ); ?>[source]" value="<?php echo esc_attr( $f['source'] ); ?>"></td>
		<td><select name="<?php echo esc_attr( $name ); ?>[type]">
			<?php foreach ( lsif_types() as $key => $text ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $f['type'], $key ); ?>><?php echo esc_html( $text ); ?></option>
			<?php endforeach; ?>
		</select></td>
		<td><input type="text" name="<?php echo esc_attr( $name ); ?>[steps]" value="<?php echo esc_attr( $f['steps'] ); ?>"></td>
		<td>
			<button type="button" class="button lsif-up" aria-label="Move up">&uarr;</button>
			<button type="button" class="button lsif-down" aria-label="Move down">&darr;</button>
			<button type="button" class="button lsif-del">Remove</button>
		</td>
	</tr>
	<?php
}

function lsif_admin_page() {
	$config = lsif_config();
	?>
	<div class="wrap">
		<h1>Inventory Filter Builder</h1>
		<p>Put this shortcode above your listing grid: <code>[lsif_filters]</code></p>
		<p>After changing the post type, click Save to reload the field suggestions.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'lsif' ); ?>
			<table class="form-table">
				<tr><th>Post type</th><td><select name="<?php echo esc_attr( LSIF_OPTION ); ?>[post_type]">
					<?php foreach ( lsif_post_types() as $type ) : ?>
						<option value="<?php echo esc_attr( $type->name ); ?>" <?php selected( $config['post_type'], $type->name ); ?>><?php echo esc_html( $type->label . ' (' . $type->name . ')' ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
				<tr><th>Grid CSS selector</th><td><input type="text" class="regular-text" name="<?php echo esc_attr( LSIF_OPTION ); ?>[selector]" value="<?php echo esc_attr( $config['selector'] ); ?>"></td></tr>
				<tr><th>AJAX (no page reload)</th><td><label><input type="checkbox" name="<?php echo esc_attr( LSIF_OPTION ); ?>[ajax]" value="1" <?php checked( $config['ajax'], 1 ); ?>> Enable</label></td></tr>
			</table>
			<table class="widefat striped">
				<thead><tr><th>Label</th><th>Field (meta: / tax: / title)</th><th>Type</th><th>Steps (Up to only, empty = from posts)</th><th>Actions</th></tr></thead>
				<tbody id="lsif-rows">
					<?php foreach ( $config['filters'] as $i => $f ) { lsif_row( $i, $f ); } ?>
				</tbody>
			</table>
			<datalist id="lsif-sources">
				<?php foreach ( lsif_sources( $config['post_type'] ) as $source ) : ?>
					<option value="<?php echo esc_attr( $source ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<template id="lsif-template"><?php lsif_row( '__i__', array( 'label' => '', 'source' => '', 'type' => 'select', 'steps' => '' ) ); ?></template>
			<p><button type="button" class="button" id="lsif-add">+ Add filter</button></p>
			<?php submit_button(); ?>
		</form>
	</div>
	<script>
	(function () {
		var rows = document.getElementById('lsif-rows'), next = Date.now();
		document.getElementById('lsif-add').addEventListener('click', function () {
			rows.insertAdjacentHTML('beforeend', document.getElementById('lsif-template').innerHTML.replace(/__i__/g, next++));
		});
		rows.addEventListener('click', function (e) {
			var tr = e.target.closest('tr'), c = e.target.classList;
			if (c.contains('lsif-del')) tr.remove();
			if (c.contains('lsif-up') && tr.previousElementSibling) rows.insertBefore(tr, tr.previousElementSibling);
			if (c.contains('lsif-down') && tr.nextElementSibling) rows.insertBefore(tr.nextElementSibling, tr);
		});
	})();
	</script>
	<?php
}

require __DIR__ . '/inventory.php';
