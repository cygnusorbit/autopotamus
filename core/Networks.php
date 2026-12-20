<?php
/**
 * Affiliate networks the owner can use. Only facts read from the network's own pages are stored as rules; anything not read says so.
 * Amazon Associates: the disclosure sentence is the one in Amazon's Operating Agreement (section 5, read 2026-12-19).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Networks {

	public const DISCLOSURE_MAX = 300;

	/**
	 * Default disclosure for networks that have no required wording.
	 */
	public static function default_disclosure(): string {
		return __( 'This page contains affiliate links. We may earn a commission if you buy through them, at no extra cost to you.', 'autopotamus' );
	}

	/**
	 * The networks this plugin knows.
	 *
	 * @return array<string,array{name:string,disclosure:string,fixed:bool,rules:string,rules_url:string}>
	 */
	public static function catalog(): array {
		return array(
			'amazon' => array(
				'name'       => __( 'Amazon Associates', 'autopotamus' ),
				'disclosure' => 'As an Amazon Associate I earn from qualifying purchases.',
				'fixed'      => true,
				'rules'      => __( 'Amazon requires this sentence to be shown clearly and prominently on your site. Rules on shortening or hiding links, showing prices and using links in email are in Amazon\'s Program Policies. They were not read for this plugin, so check them yourself.', 'autopotamus' ),
				'rules_url'  => 'https://affiliate-program.amazon.com/help/operating/agreement',
			),
			'other'  => array(
				'name'       => __( 'Other network', 'autopotamus' ),
				'disclosure' => '',
				'fixed'      => false,
				'rules'      => __( 'Use this for any other affiliate program. The default disclosure text from Settings is shown. Check the program\'s own rules, because none are checked here.', 'autopotamus' ),
				'rules_url'  => '',
			),
		);
	}

	/**
	 * One network, or null.
	 *
	 * @param string $id Network id.
	 * @return array<string,mixed>|null
	 */
	public static function get( string $id ): ?array {
		$all = self::catalog();
		return $all[ $id ] ?? null;
	}

	/**
	 * Ids of the networks the owner switched on.
	 *
	 * @return string[]
	 */
	public static function enabled(): array {
		$on = Settings::get( 'rev_networks' );
		$out = array();
		foreach ( array_keys( self::catalog() ) as $id ) {
			if ( is_array( $on ) && ! empty( $on[ $id ] ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Disclosure text for a network: the network's required sentence, or the owner's default text.
	 *
	 * @param string $id Network id.
	 */
	public static function disclosure( string $id ): string {
		$net = self::get( $id );
		if ( ! $net ) {
			return '';
		}
		if ( '' !== $net['disclosure'] ) {
			return $net['disclosure'];
		}
		$text = (string) Settings::get( 'rev_disclosure' );
		return '' !== $text ? $text : self::default_disclosure();
	}

	/**
	 * Does a link belong to the chosen network? Only Amazon is checked (its own addresses); other networks accept any link.
	 *
	 * @param string $id  Network id.
	 * @param string $url Link.
	 */
	public static function host_ok( string $id, string $url ): bool {
		if ( 'amazon' !== $id ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		if ( in_array( $host, array( 'amzn.to', 'a.co', 'amzn.com', 'amzn.eu', 'amzn.asia' ), true ) ) {
			return true;
		}
		return 1 === preg_match( '/(^|\.)amazon\.(?:com(?:\.(?:au|br|mx|tr|be))?|co\.(?:uk|jp)|de|fr|it|es|ca|in|nl|se|pl|sg|ae|sa|eg|ie)$/', $host );
	}
}
