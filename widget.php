<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSIF_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'lsif_inventory';
	}

	public function get_title() {
		return 'LS Inventory';
	}

	public function get_icon() {
		return 'eicon-posts-grid';
	}

	public function get_categories() {
		return array( 'general' );
	}

	// Output depends on the URL, so Elementor must not cache it.
	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => 'Inventory' ) );
		$this->add_control( 'filter', array( 'label' => 'Show filter', 'type' => \Elementor\Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->add_control( 'cards', array( 'label' => 'Show car cards', 'type' => \Elementor\Controls_Manager::SWITCHER, 'default' => '' ) );
		$this->add_control( 'selector', array( 'label' => 'Your grid CSS selector', 'type' => \Elementor\Controls_Manager::TEXT, 'placeholder' => '.jet-listing-grid', 'condition' => array( 'cards!' => 'yes' ) ) );
		$this->add_control( 'columns', array( 'label' => 'Columns', 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 3, 'min' => 1, 'max' => 6, 'condition' => array( 'cards' => 'yes' ) ) );
		$this->add_control( 'limit', array( 'label' => 'Number of cars (-1 = all)', 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => -1, 'condition' => array( 'cards' => 'yes' ) ) );
		$this->add_control( 'button', array( 'label' => 'Button text', 'type' => \Elementor\Controls_Manager::TEXT, 'default' => 'View Details', 'condition' => array( 'cards' => 'yes' ) ) );
		foreach ( array( 'range' => 'Range field', 'year' => 'Year field', 'price' => 'Price field' ) as $key => $label ) {
			$this->add_control( $key, array( 'label' => $label, 'type' => \Elementor\Controls_Manager::TEXT, 'placeholder' => 'Auto', 'condition' => array( 'cards' => 'yes' ) ) );
		}
		$this->end_controls_section();
		$this->register_styles();
	}

	private function section( $id, $label, $cards_only = false ) {
		$args = array( 'label' => $label, 'tab' => \Elementor\Controls_Manager::TAB_STYLE );
		if ( $cards_only ) {
			$args['condition'] = array( 'cards' => 'yes' );
		}
		$this->start_controls_section( $id, $args );
	}

	private function color( $id, $label, $selector, $property ) {
		$this->add_control( $id, array(
			'label'     => $label,
			'type'      => \Elementor\Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} ' . $selector => $property . ': {{VALUE}};' ),
		) );
	}

	private function size( $id, $label, $selector, $property, $max ) {
		$this->add_responsive_control( $id, array(
			'label'      => $label,
			'type'       => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range'      => array( 'px' => array( 'min' => 0, 'max' => $max ) ),
			'selectors'  => array( '{{WRAPPER}} ' . $selector => $property . ': {{SIZE}}{{UNIT}};' ),
		) );
	}

	private function font( $id, $label, $selector ) {
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array(
			'name'     => $id,
			'label'    => $label,
			'selector' => '{{WRAPPER}} ' . $selector,
		) );
	}

	private function register_styles() {
		$fields = '.lsif select, {{WRAPPER}} .lsif input[type=number]';

		$this->section( 'style_box', 'Filter Box' );
		$this->color( 'box_bg', 'Background', '.lsif', 'background-color' );
		$this->color( 'box_border', 'Border color', '.lsif', 'border-color' );
		$this->size( 'box_radius', 'Border radius', '.lsif', 'border-radius', 60 );
		$this->size( 'box_padding', 'Padding', '.lsif', 'padding', 80 );
		$this->size( 'box_gap', 'Gap between fields', '.lsif', 'gap', 60 );
		$this->add_responsive_control( 'box_space', array(
			'label'     => 'Space below',
			'type'      => \Elementor\Controls_Manager::SLIDER,
			'range'     => array( 'px' => array( 'min' => 0, 'max' => 100 ) ),
			'selectors' => array( '{{WRAPPER}} .lsif' => 'margin-bottom: {{SIZE}}px !important;' ),
		) );
		$this->end_controls_section();

		$this->section( 'style_fields', 'Labels and Fields' );
		$this->color( 'label_color', 'Label color', '.lsif-field legend', 'color' );
		$this->font( 'label_font', 'Label typography', '.lsif-field legend' );
		$this->color( 'field_text', 'Field text color', $fields, 'color' );
		$this->color( 'field_bg', 'Field background', $fields, 'background-color' );
		$this->color( 'field_border', 'Field border color', $fields, 'border-color' );
		$this->size( 'field_radius', 'Field radius', $fields, 'border-radius', 40 );
		$this->size( 'field_height', 'Field height', $fields, 'height', 80 );
		$this->font( 'field_font', 'Field typography', '.lsif select' );
		$this->end_controls_section();

		$this->section( 'style_search', 'Search and Reset' );
		$this->color( 'search_bg', 'Button background', '.lsif button', 'background-color' );
		$this->color( 'search_text', 'Button text', '.lsif button', 'color' );
		$this->color( 'search_bg_hover', 'Hover background', '.lsif button:hover', 'background-color' );
		$this->color( 'search_text_hover', 'Hover text', '.lsif button:hover', 'color' );
		$this->size( 'search_radius', 'Button radius', '.lsif button', 'border-radius', 40 );
		$this->font( 'search_font', 'Button typography', '.lsif button' );
		$this->color( 'reset_color', 'Reset color', '.lsif-reset', 'color' );
		$this->end_controls_section();

		$this->section( 'style_cards', 'Cards', true );
		$this->color( 'card_bg', 'Background', '.lsif-card', 'background-color' );
		$this->color( 'card_border', 'Border color', '.lsif-card', 'border-color' );
		$this->size( 'card_radius', 'Border radius', '.lsif-card', 'border-radius', 40 );
		$this->size( 'card_gap', 'Gap between cards', '.lsif-grid', 'gap', 60 );
		$this->color( 'meta_color', 'Range and year color', '.lsif-meta', 'color' );
		$this->color( 'icon_color', 'Icon color', '.lsif-meta .dashicons', 'color' );
		$this->color( 'title_color', 'Title color', '.lsif-card h3', 'color' );
		$this->font( 'title_font', 'Title typography', '.lsif-card h3' );
		$this->color( 'price_color', 'Price color', '.lsif-price', 'color' );
		$this->font( 'price_font', 'Price typography', '.lsif-price' );
		$this->color( 'view_text', 'Button text', '.lsif-button', 'color' );
		$this->color( 'view_bg', 'Button background', '.lsif-button', 'background-color' );
		$this->color( 'view_border', 'Button border', '.lsif-button', 'border-color' );
		$this->color( 'view_bg_hover', 'Button hover background', '.lsif-button:hover', 'background-color' );
		$this->color( 'view_text_hover', 'Button hover text', '.lsif-button:hover', 'color' );
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		// Escaping happens inside lsif_inventory().
		echo lsif_inventory( array(
			'filter'  => 'yes' === $s['filter'] ? 'yes' : 'no',
			'cards'   => 'yes' === $s['cards'] ? 'yes' : 'no',
			'selector' => isset( $s['selector'] ) ? $s['selector'] : '',
			'columns' => $s['columns'],
			'limit'   => $s['limit'],
			'button'  => $s['button'],
			'range'   => $s['range'],
			'year'    => $s['year'],
			'price'   => $s['price'],
		) );
	}
}
