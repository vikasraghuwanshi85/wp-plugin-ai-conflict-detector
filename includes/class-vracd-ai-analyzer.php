<?php
/**
 * AI provider integration (Anthropic / OpenAI, user's own key).
 *
 * @package VRACD_Conflict_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the gathered diagnostic context (active plugins, recent errors,
 * detected hook/function overlaps) to an AI provider and returns a
 * plain-English diagnosis with suggested next steps.
 *
 * Supports Anthropic (Claude) and OpenAI — the user supplies their own API key
 * in Settings, so there's no plugin-side API cost or key management. See the
 * "External services" section of readme.txt for exactly what is sent and when.
 */
class VRACD_AI_Analyzer {

	/**
	 * Analyze a diagnostic context via the configured provider.
	 *
	 * @param array $context Clean context array.
	 * @return string|WP_Error
	 */
	public static function analyze( array $context ) {
		$settings = get_option( 'vracd_settings', array() );
		$provider = isset( $settings['ai_provider'] ) ? $settings['ai_provider'] : 'anthropic';
		$api_key  = isset( $settings['api_key'] ) ? trim( $settings['api_key'] ) : '';

		if ( empty( $api_key ) ) {
			return new WP_Error( 'vracd_no_api_key', __( 'No API key configured. Go to Conflict Analyzer → Settings and add your Anthropic or OpenAI API key.', 'vracd-conflict-analyzer' ) );
		}

		$prompt = self::build_prompt( $context );

		if ( 'openai' === $provider ) {
			return self::call_openai( $prompt, $api_key );
		}

		return self::call_anthropic( $prompt, $api_key );
	}

	/**
	 * Builds a focused, structured prompt from the raw diagnostic data.
	 *
	 * @param array $context Clean context array.
	 * @return string
	 */
	private static function build_prompt( array $context ) {
		$plugins_list = '';
		foreach ( $context['plugins'] as $p ) {
			$name    = isset( $p['name'] ) ? $p['name'] : 'Unknown';
			$version = isset( $p['version'] ) ? $p['version'] : '?';
			$plugins_list .= "- {$name} (v{$version})\n";
		}

		$conflicts_text = '';
		if ( ! empty( $context['conflicts'] ) ) {
			foreach ( $context['conflicts'] as $c ) {
				$severity    = isset( $c['severity'] ) ? $c['severity'] : 'unknown';
				$description = isset( $c['description'] ) ? $c['description'] : '';
				$conflicts_text .= "- [{$severity}] {$description}\n";
			}
		} else {
			$conflicts_text = "None detected by static scan.\n";
		}

		if ( ! empty( $context['errors'] ) ) {
			$errors_text = implode( "\n", array_slice( $context['errors'], -60 ) ); // Last 60 lines max in prompt.
		} else {
			$errors_text = 'No recent PHP errors captured.';
		}

		$env         = isset( $context['environment'] ) ? $context['environment'] : array();
		$wp_version  = isset( $env['wp_version'] ) ? $env['wp_version'] : '?';
		$php_version = isset( $env['php_version'] ) ? $env['php_version'] : '?';
		$theme       = isset( $env['theme'] ) ? $env['theme'] : '?';

		$prompt = 'You are a senior WordPress developer helping debug a plugin conflict on a live site. '
			. 'Be direct and practical. Identify the MOST LIKELY root cause first, then list concrete next steps '
			. '(e.g. specific plugins to deactivate to test, specific code to check). If you\'re not confident, say so '
			. "and explain what additional info would help. Keep it under 300 words.\n\n"
			. "ENVIRONMENT:\n"
			. "WordPress {$wp_version}, PHP {$php_version}, Theme: {$theme}\n\n"
			. "ACTIVE PLUGINS:\n{$plugins_list}\n"
			. "STATIC ANALYSIS FINDINGS (hook/function overlaps detected by scanning plugin source):\n{$conflicts_text}\n"
			. "RECENT PHP ERROR LOG (most recent last):\n{$errors_text}\n";

		return $prompt;
	}

	/**
	 * Call the Anthropic Messages API.
	 *
	 * @param string $prompt  The prompt text.
	 * @param string $api_key User's Anthropic API key.
	 * @return string|WP_Error
	 */
	private static function call_anthropic( $prompt, $api_key ) {
		$response = wp_remote_post(
			'https://api.anthropic.com/v1/messages',
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type'      => 'application/json',
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => 'claude-sonnet-4-6',
						'max_tokens' => 700,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => $prompt,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$message = isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'Unknown error from Anthropic API.', 'vracd-conflict-analyzer' );
			/* translators: 1: HTTP status code, 2: error message. */
			return new WP_Error( 'vracd_api_error', sprintf( __( 'Anthropic API error (%1$d): %2$s', 'vracd-conflict-analyzer' ), $code, $message ) );
		}

		$text = '';
		if ( ! empty( $body['content'] ) && is_array( $body['content'] ) ) {
			foreach ( $body['content'] as $block ) {
				if ( isset( $block['type'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
		}

		return $text ? $text : new WP_Error( 'vracd_empty_response', __( 'Received an empty response from the AI provider.', 'vracd-conflict-analyzer' ) );
	}

	/**
	 * Call the OpenAI Chat Completions API.
	 *
	 * @param string $prompt  The prompt text.
	 * @param string $api_key User's OpenAI API key.
	 * @return string|WP_Error
	 */
	private static function call_openai( $prompt, $api_key ) {
		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'    => wp_json_encode(
					array(
						'model'      => 'gpt-4o-mini',
						'max_tokens' => 700,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => $prompt,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$message = isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'Unknown error from OpenAI API.', 'vracd-conflict-analyzer' );
			/* translators: 1: HTTP status code, 2: error message. */
			return new WP_Error( 'vracd_api_error', sprintf( __( 'OpenAI API error (%1$d): %2$s', 'vracd-conflict-analyzer' ), $code, $message ) );
		}

		$text = isset( $body['choices'][0]['message']['content'] ) ? $body['choices'][0]['message']['content'] : '';

		return $text ? $text : new WP_Error( 'vracd_empty_response', __( 'Received an empty response from the AI provider.', 'vracd-conflict-analyzer' ) );
	}
}
