<?php
/**
 * An AI provider. One interface for every provider so screens, the pipeline and MCP never depend on a vendor.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Providers;

defined( 'ABSPATH' ) || exit;

interface Provider {

	/**
	 * Id: lowercase letters, digits and underscore (also used in the secret id "provider_<id>").
	 */
	public function id(): string;

	/**
	 * Display name.
	 */
	public function name(): string;

	/**
	 * Check a key against the provider. Makes one external request, so call it only when the owner asked for it.
	 *
	 * @param string $key API key.
	 * @return array{ok:bool,message:string}
	 */
	public function test( string $key ): array;

	/**
	 * Ask the model for text. Makes one external request, so call it only when the owner asked for it.
	 *
	 * @param string $key        API key.
	 * @param string $model      Model name the owner entered.
	 * @param string $prompt     Prompt text.
	 * @param int    $max_tokens Upper limit for the reply length.
	 * @return array{ok:bool,message:string,text:string,tokens_in:int,tokens_out:int}
	 */
	public function generate( string $key, string $model, string $prompt, int $max_tokens ): array;
}
