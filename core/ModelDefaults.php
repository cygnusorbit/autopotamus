<?php
/**
 * The model each provider uses when the owner has not chosen one, and list prices in USD per 1M tokens.
 * Prices are copied from each provider's own price page on the date in CHECKED and are used only to estimate spending.
 * Nothing is requested from anywhere: this list ships with the plugin. Add-ons change it with the autopotamus_model_defaults filter.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class ModelDefaults {

	public const CHECKED = '2026-12-24';

	/**
	 * Provider id => image model and its estimated price in USD for one landscape image. A quality is sent only where the price depends on it.
	 *
	 * @return array<string,array{model:string,price:string,quality:string}>
	 */
	public static function images(): array {
		$list = apply_filters(
			'autopotamus_image_model_defaults',
			array(
				'openai' => array( 'model' => 'gpt-image-2', 'price' => '0.041', 'quality' => 'medium' ),
				'gemini' => array( 'model' => 'gemini-3.1-flash-lite-image', 'price' => '0.034', 'quality' => '' ),
			)
		);
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Provider id => default model and the priced models (model => array( input price, output price )).
	 *
	 * @return array<string,array{default:string,models:array<string,array{0:string,1:string}>}>
	 */
	public static function all(): array {
		$list = array(
			'openai'    => array(
				'default' => 'gpt-6.2-sol',
				'models'  => array(
					'gpt-6.2-sol'    => array( '2', '10' ),
					'gpt-6-luna'     => array( '0.1', '0.5' ),
					'gpt-6.3-astra'  => array( '8', '40' ),
				),
			),
			'anthropic' => array(
				'default' => 'claude-sonnet-5-6',
				'models'  => array(
					'claude-sonnet-5-6' => array( '2', '10' ),
					'claude-haiku-5-5'  => array( '0.1', '0.5' ),
					'claude-opus-5-6'   => array( '4', '20' ),
				),
			),
			// Google's Flash price doubles on January 1, 2027, so the higher price is listed: an estimate that is too high stops early, not late.
			'gemini'    => array(
				'default' => 'gemini-3.8-flash',
				'models'  => array(
					'gemini-3.8-flash'       => array( '1.5', '7.5' ),
					'gemini-3.5-flash-lite'  => array( '0.3', '2.5' ),
					'gemini-3.1-pro-preview' => array( '2', '12' ),
				),
			),
		);
		$list = apply_filters( 'autopotamus_model_defaults', $list );
		return is_array( $list ) ? $list : array();
	}
}
