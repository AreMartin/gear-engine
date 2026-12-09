<?php
/**
 * Unified multi-provider AI client for Google Gemini and Anthropic Claude.
 *
 * Centralizes payload formatting, thinking/reasoning controls, tool calling,
 * structured JSON outputs, live model discovery, and optional failover.
 *
 * @package GearEngine
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_AI_Client
 */
class Gear_Engine_AI_Client {

	public const PROVIDER_GEMINI = 'gemini';
	public const PROVIDER_CLAUDE = 'claude';

	public const DEFAULT_GEMINI_MODEL = 'gemini-3.8-flash';
	public const DEFAULT_CLAUDE_MODEL = 'claude-haiku-5-5';

	public const CLAUDE_MODELS_CACHE_KEY = 'gear_engine_available_claude_models';
	public const MODELS_CACHE_TTL        = 604800; // 7 days.
	public const ANTHROPIC_API_VERSION   = '2023-06-01';

	/**
	 * Return the active AI provider slug ('gemini' or 'claude').
	 *
	 * @return string
	 */
	public static function get_active_provider(): string {
		return self::PROVIDER_CLAUDE === get_option( 'gear_engine_ai_provider', self::PROVIDER_GEMINI )
			? self::PROVIDER_CLAUDE
			: self::PROVIDER_GEMINI;
	}

	/**
	 * Return the configured API key for a provider.
	 *
	 * @param string|null $provider Provider slug, or null for active provider.
	 * @return string
	 */
	public static function get_api_key( ?string $provider = null ): string {
		$target = $provider ?? self::get_active_provider();
		if ( self::PROVIDER_CLAUDE === $target ) {
			return trim( (string) get_option( 'gear_engine_anthropic_key', '' ) );
		}

		return trim( (string) get_option( 'gae_google_ai_key', '' ) );
	}

	/**
	 * Return the configured model identifier for a provider.
	 *
	 * @param string|null $provider Provider slug, or null for active provider.
	 * @return string
	 */
	public static function get_model( ?string $provider = null ): string {
		$target = $provider ?? self::get_active_provider();
		if ( self::PROVIDER_CLAUDE === $target ) {
			$model = trim( (string) get_option( 'gear_engine_anthropic_model', self::DEFAULT_CLAUDE_MODEL ) );
			return '' !== $model ? $model : self::DEFAULT_CLAUDE_MODEL;
		}

		$model = trim( (string) get_option( 'gae_ai_model', self::DEFAULT_GEMINI_MODEL ) );
		return '' !== $model ? $model : self::DEFAULT_GEMINI_MODEL;
	}

	/**
	 * Return validated Gemini thinking level ('LOW', 'MEDIUM', or 'HIGH').
	 *
	 * Never returns 'MINIMAL' since gemini-3.8-flash rejects it with 400 INVALID_ARGUMENT.
	 *
	 * @return string
	 */
	public static function get_gemini_thinking_level(): string {
		$raw = strtoupper( trim( (string) get_option( 'gear_engine_gemini_thinking_level', 'LOW' ) ) );
		if ( in_array( $raw, array( 'LOW', 'MEDIUM', 'HIGH' ), true ) ) {
			return $raw;
		}

		return 'LOW';
	}

	/**
	 * Return validated Claude adaptive thinking effort ('low', 'medium', or 'high').
	 *
	 * @return string
	 */
	public static function get_claude_effort(): string {
		$raw = strtolower( trim( (string) get_option( 'gear_engine_claude_effort', 'low' ) ) );
		if ( in_array( $raw, array( 'low', 'medium', 'high' ), true ) ) {
			return $raw;
		}

		return 'low';
	}

	/**
	 * Whether a Claude model identifier targets the Claude 5.x generation.
	 *
	 * @param string $model Claude model ID.
	 * @return bool
	 */
	private static function is_claude_5_model( string $model ): bool {
		return 1 === preg_match( '/claude-(?:haiku|sonnet|opus)-5/i', $model );
	}

	/**
	 * Whether automatic cross-provider failover is enabled.
	 *
	 * @return bool
	 */
	public static function is_failover_enabled(): bool {
		return (bool) get_option( 'gear_engine_ai_failover', true );
	}

	/**
	 * Default curated list of Anthropic Claude models.
	 *
	 * @return array<string, string>
	 */
	public static function get_default_claude_models(): array {
		return array(
			'claude-haiku-5-5'  => 'Claude Haiku 5.5 (Fastest & Lowest Cost - Recommended)',
			'claude-haiku-4-5'  => 'Claude Haiku 4.5 (Legacy Fast)',
			'claude-sonnet-4-5' => 'Claude Sonnet 4.5 (Balanced Reasoning)',
		);
	}

	/**
	 * Retrieve available Anthropic Claude models from /v1/models or cached transient.
	 *
	 * @param bool $force_refresh Whether to bypass transient cache.
	 * @return array<string, string>
	 */
	public static function get_available_claude_models( bool $force_refresh = false ): array {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::CLAUDE_MODELS_CACHE_KEY );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				return $cached;
			}
		}

		$defaults = self::get_default_claude_models();
		$api_key  = self::get_api_key( self::PROVIDER_CLAUDE );

		if ( '' !== $api_key ) {
			$response = wp_remote_get(
				'https://api.anthropic.com/v1/models?limit=100',
				array(
					'timeout' => 15,
					'headers' => array(
						'x-api-key'         => $api_key,
						'anthropic-version' => self::ANTHROPIC_API_VERSION,
					),
				)
			);

			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( ! empty( $body['data'] ) && is_array( $body['data'] ) ) {
					$models = array();

					if ( isset( $defaults[ self::DEFAULT_CLAUDE_MODEL ] ) ) {
						$models[ self::DEFAULT_CLAUDE_MODEL ] = $defaults[ self::DEFAULT_CLAUDE_MODEL ];
					}

					foreach ( $body['data'] as $item ) {
						if ( ! is_array( $item ) ) {
							continue;
						}
						$id = trim( (string) ( $item['id'] ?? '' ) );
						if ( '' === $id ) {
							continue;
						}
						$lifecycle = strtolower( (string) ( $item['lifecycle'] ?? 'active' ) );
						if ( in_array( $lifecycle, array( 'retired', 'deprecated' ), true ) ) {
							continue;
						}
						$display = ! empty( $item['display_name'] ) ? (string) $item['display_name'] : $id;
						if ( ! isset( $models[ $id ] ) ) {
							$models[ $id ] = $display;
						}
					}

					foreach ( $defaults as $def_key => $def_label ) {
						if ( ! isset( $models[ $def_key ] ) ) {
							$models[ $def_key ] = $def_label;
						}
					}

					if ( ! empty( $models ) ) {
						set_transient( self::CLAUDE_MODELS_CACHE_KEY, $models, self::MODELS_CACHE_TTL );
						return $models;
					}
				}
			}
		}

		set_transient( self::CLAUDE_MODELS_CACHE_KEY, $defaults, self::MODELS_CACHE_TTL );
		return $defaults;
	}

	/**
	 * Dispatch live model discovery to the requested provider.
	 *
	 * @param string $provider      Provider slug ('gemini' or 'claude').
	 * @param bool   $force_refresh Whether to bypass transient cache.
	 * @return array<string, string>
	 */
	public static function get_available_models( string $provider, bool $force_refresh = false ): array {
		if ( self::PROVIDER_CLAUDE === $provider ) {
			return self::get_available_claude_models( $force_refresh );
		}

		return Gear_Engine_AI_API::get_available_models( $force_refresh );
	}

	/**
	 * Execute a normalized generation request against the configured provider (with optional failover).
	 *
	 * @param array<string, mixed> $request Normalized request descriptor.
	 * @return array<string, mixed> Normalized result: ok, text, tool_calls, raw_turn, provider, model, error, status.
	 */
	public static function generate( array $request ): array {
		$primary = isset( $request['provider'] ) && is_string( $request['provider'] )
			? $request['provider']
			: self::get_active_provider();

		if ( ! in_array( $primary, array( self::PROVIDER_GEMINI, self::PROVIDER_CLAUDE ), true ) ) {
			$primary = self::PROVIDER_GEMINI;
		}

		$allow_failover = ! array_key_exists( 'allow_failover', $request ) || (bool) $request['allow_failover'];
		$secondary      = ( self::PROVIDER_GEMINI === $primary ) ? self::PROVIDER_CLAUDE : self::PROVIDER_GEMINI;

		$primary_key = self::get_api_key( $primary );
		if ( '' === $primary_key ) {
			if ( $allow_failover && self::is_failover_enabled() && '' !== self::get_api_key( $secondary ) ) {
				return self::execute_provider( $secondary, $request );
			}

			return array(
				'ok'         => false,
				'text'       => '',
				'tool_calls' => array(),
				'raw_turn'   => null,
				'provider'   => $primary,
				'model'      => self::get_model( $primary ),
				'error'      => 'missing_api_key',
				'status'     => 0,
			);
		}

		$result = self::execute_provider( $primary, $request );

		if (
			! $result['ok']
			&& $allow_failover
			&& self::is_failover_enabled()
			&& self::is_failover_eligible_error( (int) ( $result['status'] ?? 0 ), (string) ( $result['error'] ?? '' ) )
			&& '' !== self::get_api_key( $secondary )
		) {
			// Drop provider-specific raw_turn when crossing over to another provider.
			$fallback_request = $request;
			unset( $fallback_request['tool_exchange'], $fallback_request['tool_exchanges'] );
			return self::execute_provider( $secondary, $fallback_request );
		}

		return $result;
	}

	/**
	 * Build a Gemini generateContent payload from a neutral request descriptor.
	 *
	 * @param array<string, mixed> $request Neutral request descriptor.
	 * @param string               $model   Target Gemini model ID.
	 * @return array<string, mixed>
	 */
	public static function build_gemini_payload( array $request, string $model ): array {
		$contents = array();
		foreach ( (array) ( $request['messages'] ?? array() ) as $msg ) {
			if ( ! is_array( $msg ) ) {
				continue;
			}
			$role = (string) ( $msg['role'] ?? 'user' );
			if ( 'assistant' === $role ) {
				$role = 'model';
			}
			if ( isset( $msg['parts'] ) && is_array( $msg['parts'] ) ) {
				$contents[] = array(
					'role'  => $role,
					'parts' => $msg['parts'],
				);
				continue;
			}
			$text = (string) ( $msg['text'] ?? '' );
			if ( '' !== $text ) {
				$contents[] = array(
					'role'  => $role,
					'parts' => array( array( 'text' => $text ) ),
				);
			}
		}

		$gemini_exchanges = array();
		if ( ! empty( $request['tool_exchanges'] ) && is_array( $request['tool_exchanges'] ) ) {
			$gemini_exchanges = $request['tool_exchanges'];
		} elseif ( ! empty( $request['tool_exchange'] ) && is_array( $request['tool_exchange'] ) ) {
			$gemini_exchanges = array( $request['tool_exchange'] );
		}

		foreach ( $gemini_exchanges as $exchange ) {
			if ( ! is_array( $exchange ) ) {
				continue;
			}
			if ( ! empty( $exchange['raw_turn'] ) && is_array( $exchange['raw_turn'] ) ) {
				$contents[] = $exchange['raw_turn'];
			}
			$fn_parts = array();
			foreach ( (array) ( $exchange['tool_results'] ?? array() ) as $tr ) {
				if ( ! is_array( $tr ) ) {
					continue;
				}
				$fn_parts[] = array(
					'functionResponse' => array(
						'name'     => (string) ( $tr['name'] ?? '' ),
						'response' => array( 'result' => $tr['result'] ?? null ),
					),
				);
			}
			if ( ! empty( $fn_parts ) ) {
				$contents[] = array(
					'role'  => 'function',
					'parts' => $fn_parts,
				);
			}
		}

		$gen_config = array(
			'temperature'     => isset( $request['temperature'] ) ? (float) $request['temperature'] : 0.1,
			'maxOutputTokens' => isset( $request['max_tokens'] ) ? max( 128, (int) $request['max_tokens'] ) : 1200,
		);

		if ( isset( $request['top_p'] ) ) {
			$gen_config['topP'] = (float) $request['top_p'];
		}

		$thinking_level = strtoupper( (string) ( $request['thinking_level'] ?? self::get_gemini_thinking_level() ) );
		if ( ! in_array( $thinking_level, array( 'LOW', 'MEDIUM', 'HIGH' ), true ) ) {
			$thinking_level = 'LOW';
		}

		$model_lower = strtolower( $model );
		if ( 0 === strpos( $model_lower, 'gemini-3' ) ) {
			$gen_config['thinkingConfig'] = array(
				'thinkingLevel' => $thinking_level,
			);
		} elseif ( 0 === strpos( $model_lower, 'gemini-2.5' ) ) {
			$budget_map                   = array(
				'LOW'    => 0,
				'MEDIUM' => 512,
				'HIGH'   => 2048,
			);
			$gen_config['thinkingConfig'] = array(
				'thinkingBudget' => $budget_map[ $thinking_level ] ?? 0,
			);
		}

		$disable_tools = ! empty( $request['disable_further_tools'] );
		$tools         = $disable_tools ? array() : (array) ( $request['tools'] ?? array() );
		$expect_json   = ! empty( $request['expect_json'] );
		$schema        = $request['response_schema'] ?? null;

		if ( $expect_json && empty( $tools ) ) {
			$gen_config['responseMimeType'] = 'application/json';
			if ( is_array( $schema ) && ! empty( $schema ) ) {
				$gen_config['responseSchema'] = self::normalize_gemini_schema( $schema );
			}
		}

		$payload = array(
			'contents'         => $contents,
			'generationConfig' => $gen_config,
		);

		if ( ! empty( $request['system'] ) && is_string( $request['system'] ) ) {
			$payload['systemInstruction'] = array(
				'parts' => array( array( 'text' => $request['system'] ) ),
			);
		}

		if ( ! empty( $tools ) ) {
			$declarations = array();
			foreach ( $tools as $tool ) {
				if ( ! is_array( $tool ) || empty( $tool['name'] ) ) {
					continue;
				}
				$declarations[] = array(
					'name'        => (string) $tool['name'],
					'description' => (string) ( $tool['description'] ?? '' ),
					'parameters'  => self::normalize_gemini_schema( (array) ( $tool['parameters'] ?? array() ) ),
				);
			}
			if ( ! empty( $declarations ) ) {
				$payload['tools'] = array(
					array( 'function_declarations' => $declarations ),
				);
			}
		}

		return $payload;
	}

	/**
	 * Build an Anthropic Claude /v1/messages payload from a neutral request descriptor.
	 *
	 * @param array<string, mixed> $request Neutral request descriptor.
	 * @param string               $model   Target Claude model ID.
	 * @return array<string, mixed>
	 */
	public static function build_claude_payload( array $request, string $model ): array {
		$raw_messages = array();
		foreach ( (array) ( $request['messages'] ?? array() ) as $msg ) {
			if ( ! is_array( $msg ) ) {
				continue;
			}
			$role = (string) ( $msg['role'] ?? 'user' );
			if ( 'model' === $role ) {
				$role = 'assistant';
			}
			$role = ( 'assistant' === $role ) ? 'assistant' : 'user';
			$text = '';
			if ( isset( $msg['text'] ) && is_string( $msg['text'] ) ) {
				$text = $msg['text'];
			} elseif ( isset( $msg['parts'][0]['text'] ) && is_string( $msg['parts'][0]['text'] ) ) {
				$text = $msg['parts'][0]['text'];
			}
			if ( '' === $text ) {
				continue;
			}
			$raw_messages[] = array(
				'role'    => $role,
				'content' => $text,
			);
		}

		// Anthropic requires the first message to be 'user' and roles to alternate.
		while ( ! empty( $raw_messages ) && 'assistant' === $raw_messages[0]['role'] ) {
			array_shift( $raw_messages );
		}

		$messages = array();
		foreach ( $raw_messages as $rm ) {
			$last_idx = count( $messages ) - 1;
			if ( $last_idx >= 0 && $messages[ $last_idx ]['role'] === $rm['role'] ) {
				$messages[ $last_idx ]['content'] .= "\n\n" . $rm['content'];
			} else {
				$messages[] = $rm;
			}
		}

		// Cache the historical conversation prefix up to the turn before the current user message.
		if ( count( $messages ) >= 2 ) {
			$cache_idx = count( $messages ) - 2;
			if ( is_string( $messages[ $cache_idx ]['content'] ?? null ) && '' !== $messages[ $cache_idx ]['content'] ) {
				$messages[ $cache_idx ]['content'] = array(
					array(
						'type'          => 'text',
						'text'          => $messages[ $cache_idx ]['content'],
						'cache_control' => array( 'type' => 'ephemeral' ),
					),
				);
			}
		}

		$disable_tools = ! empty( $request['disable_further_tools'] );
		$exchanges     = array();
		if ( ! empty( $request['tool_exchanges'] ) && is_array( $request['tool_exchanges'] ) ) {
			$exchanges = array_values( array_filter( $request['tool_exchanges'], 'is_array' ) );
		} elseif ( ! empty( $request['tool_exchange'] ) && is_array( $request['tool_exchange'] ) ) {
			$exchanges = array( $request['tool_exchange'] );
		}

		$exchange_count = count( $exchanges );
		foreach ( $exchanges as $idx => $exchange ) {
			if ( ! empty( $exchange['raw_turn'] ) && is_array( $exchange['raw_turn'] ) ) {
				$messages[] = array(
					'role'    => 'assistant',
					'content' => $exchange['raw_turn'],
				);
			}
			$tool_results = array();
			foreach ( (array) ( $exchange['tool_results'] ?? array() ) as $tr ) {
				if ( ! is_array( $tr ) ) {
					continue;
				}
				$content_str    = is_string( $tr['result'] ?? null ) ? $tr['result'] : (string) wp_json_encode( $tr['result'] ?? '' );
				$tool_results[] = array(
					'type'        => 'tool_result',
					'tool_use_id' => (string) ( $tr['id'] ?? '' ),
					'content'     => $content_str,
				);
			}
			if ( ! empty( $tool_results ) ) {
				if ( $disable_tools && $idx === $exchange_count - 1 ) {
					$tool_results[] = array(
						'type' => 'text',
						'text' => 'Ikke kall flere verktøy nå. Svar brukeren direkte som 100% gyldig JSON i avtalt format (bruk "card": {"type": "none", "data": {}} hvis ingen produkter passer).',
					);
				}
				$messages[] = array(
					'role'    => 'user',
					'content' => $tool_results,
				);
			}
		}

		$is_claude_5 = self::is_claude_5_model( $model );
		$max_tokens  = isset( $request['max_tokens'] ) ? max( 128, (int) $request['max_tokens'] ) : 1200;
		$effort      = 'low';

		if ( $is_claude_5 ) {
			$raw_effort = strtolower( trim( (string) ( $request['claude_effort'] ?? self::get_claude_effort() ) ) );
			$effort     = in_array( $raw_effort, array( 'low', 'medium', 'high' ), true ) ? $raw_effort : 'low';
			if ( 'high' === $effort ) {
				$max_tokens = max( $max_tokens, 4096 );
			} elseif ( 'medium' === $effort ) {
				$max_tokens = max( $max_tokens, 2400 );
			}
		}

		$payload = array(
			'model'      => $model,
			'max_tokens' => $max_tokens,
			'messages'   => $messages,
		);

		// Legacy sampling parameters like temperature trigger 400 Bad Request on Claude 5.x models.
		if ( ! $is_claude_5 ) {
			$payload['temperature'] = isset( $request['temperature'] ) ? (float) $request['temperature'] : 0.1;
		}

		if ( ! empty( $request['system'] ) && is_string( $request['system'] ) ) {
			$payload['system'] = array(
				array(
					'type'          => 'text',
					'text'          => $request['system'],
					'cache_control' => array( 'type' => 'ephemeral' ),
				),
			);
		}

		$tools         = (array) ( $request['tools'] ?? array() );
		$expect_json   = ! empty( $request['expect_json'] );
		$schema        = $request['response_schema'] ?? null;

		if ( ! empty( $tools ) ) {
			$claude_tools = array();
			foreach ( $tools as $tool ) {
				if ( ! is_array( $tool ) || empty( $tool['name'] ) ) {
					continue;
				}
				$claude_tools[] = array(
					'name'         => (string) $tool['name'],
					'description'  => (string) ( $tool['description'] ?? '' ),
					'input_schema' => self::normalize_json_schema( (array) ( $tool['parameters'] ?? array() ) ),
				);
			}
			if ( ! empty( $claude_tools ) ) {
				$last_idx                                  = count( $claude_tools ) - 1;
				$claude_tools[ $last_idx ]['cache_control'] = array( 'type' => 'ephemeral' );
				$payload['tools']                          = $claude_tools;
				// Anthropic rejects tool_choice=none alongside tool_result / adaptive thinking blocks.
				if ( $disable_tools && empty( $exchanges ) ) {
					$payload['tool_choice'] = array( 'type' => 'none' );
				}
			}
		}

		$output_config = array();
		if ( $is_claude_5 ) {
			$output_config['effort'] = $effort;
		}

		$schema_root_type = is_array( $schema ) ? strtolower( (string) ( $schema['type'] ?? '' ) ) : '';
		if (
			$expect_json
			&& ( empty( $tools ) || $disable_tools )
			&& is_array( $schema )
			&& ! empty( $schema )
			&& 'object' === $schema_root_type
		) {
			$output_config['format'] = array(
				'type'   => 'json_schema',
				'schema' => self::normalize_json_schema( $schema ),
			);
		}

		if ( ! empty( $output_config ) ) {
			$payload['output_config'] = $output_config;
		}

		return $payload;
	}

	/**
	 * Parse a Gemini generateContent JSON response, tolerating thought parts and preserving thoughtSignature.
	 *
	 * @param array<string, mixed> $data Decoded response body.
	 * @return array<string, mixed>
	 */
	public static function parse_gemini_response( array $data ): array {
		if ( ! empty( $data['error'] ) ) {
			$msg = is_array( $data['error'] ) ? (string) ( $data['error']['message'] ?? 'Gemini API error' ) : 'Gemini API error';
			return array(
				'ok'         => false,
				'text'       => '',
				'tool_calls' => array(),
				'raw_turn'   => null,
				'error'      => $msg,
			);
		}

		$candidate = $data['candidates'][0] ?? null;
		if ( ! is_array( $candidate ) || empty( $candidate['content']['parts'] ) || ! is_array( $candidate['content']['parts'] ) ) {
			return array(
				'ok'         => false,
				'text'       => '',
				'tool_calls' => array(),
				'raw_turn'   => null,
				'error'      => 'empty_candidate',
			);
		}

		$text_parts = array();
		$tool_calls = array();

		foreach ( $candidate['content']['parts'] as $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			if ( ! empty( $part['thought'] ) ) {
				continue;
			}
			if ( isset( $part['functionCall'] ) && is_array( $part['functionCall'] ) ) {
				$fc           = $part['functionCall'];
				$tool_calls[] = array(
					'id'   => (string) ( $fc['id'] ?? '' ),
					'name' => (string) ( $fc['name'] ?? '' ),
					'args' => isset( $fc['args'] ) && is_array( $fc['args'] ) ? $fc['args'] : array(),
				);
			} elseif ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
				$text_parts[] = $part['text'];
			}
		}

		return array(
			'ok'         => true,
			'text'       => trim( implode( '', $text_parts ) ),
			'tool_calls' => $tool_calls,
			'raw_turn'   => $candidate['content'],
			'error'      => '',
		);
	}

	/**
	 * Parse an Anthropic Claude /v1/messages JSON response.
	 *
	 * @param array<string, mixed> $data Decoded response body.
	 * @return array<string, mixed>
	 */
	public static function parse_claude_response( array $data ): array {
		if ( ! empty( $data['error'] ) || 'error' === ( $data['type'] ?? '' ) ) {
			$msg = is_array( $data['error'] ?? null ) ? (string) ( $data['error']['message'] ?? 'Claude API error' ) : 'Claude API error';
			return array(
				'ok'         => false,
				'text'       => '',
				'tool_calls' => array(),
				'raw_turn'   => null,
				'error'      => $msg,
			);
		}

		$blocks = $data['content'] ?? null;
		if ( ! is_array( $blocks ) || empty( $blocks ) ) {
			return array(
				'ok'         => false,
				'text'       => '',
				'tool_calls' => array(),
				'raw_turn'   => null,
				'error'      => 'empty_candidate',
			);
		}

		$text_parts = array();
		$tool_calls = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$type = (string) ( $block['type'] ?? '' );
			if ( 'thinking' === $type || 'redacted_thinking' === $type ) {
				continue;
			}
			if ( 'tool_use' === $type ) {
				$tool_calls[] = array(
					'id'   => (string) ( $block['id'] ?? '' ),
					'name' => (string) ( $block['name'] ?? '' ),
					'args' => isset( $block['input'] ) && is_array( $block['input'] ) ? $block['input'] : array(),
				);
			} elseif ( 'text' === $type && isset( $block['text'] ) && is_string( $block['text'] ) ) {
				$text_parts[] = $block['text'];
			}
		}

		return array(
			'ok'         => true,
			'text'       => trim( implode( '', $text_parts ) ),
			'tool_calls' => $tool_calls,
			'raw_turn'   => $blocks,
			'error'      => '',
		);
	}

	/**
	 * Perform the remote HTTP call for a given provider.
	 *
	 * @param string               $provider Provider slug.
	 * @param array<string, mixed> $request  Neutral request descriptor.
	 * @return array<string, mixed>
	 */
	private static function execute_provider( string $provider, array $request ): array {
		$api_key = self::get_api_key( $provider );
		$model   = isset( $request['model'] ) && is_string( $request['model'] ) && '' !== $request['model']
			? $request['model']
			: self::get_model( $provider );
		$timeout = isset( $request['timeout'] ) ? max( 5, (int) $request['timeout'] ) : 35;

		if ( self::PROVIDER_CLAUDE === $provider ) {
			$url     = 'https://api.anthropic.com/v1/messages';
			$headers = array(
				'Content-Type'      => 'application/json',
				'x-api-key'         => $api_key,
				'anthropic-version' => self::ANTHROPIC_API_VERSION,
			);
			$payload = self::build_claude_payload( $request, $model );
		} else {
			$url     = sprintf(
				'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
				rawurlencode( $model )
			);
			$headers = array(
				'Content-Type'   => 'application/json',
				'x-goog-api-key' => $api_key,
			);
			$payload = self::build_gemini_payload( $request, $model );
		}

		$response = wp_remote_post(
			$url,
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
				'timeout' => $timeout,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'         => false,
				'text'       => '',
				'tool_calls' => array(),
				'raw_turn'   => null,
				'provider'   => $provider,
				'model'      => $model,
				'error'      => $response->get_error_message(),
				'status'     => 0,
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$decoded     = json_decode( wp_remote_retrieve_body( $response ), true );
		$data        = is_array( $decoded ) ? $decoded : array();

		$parsed = ( self::PROVIDER_CLAUDE === $provider )
			? self::parse_claude_response( $data )
			: self::parse_gemini_response( $data );

		if ( $status_code >= 400 && $parsed['ok'] ) {
			$parsed['ok']    = false;
			$parsed['error'] = 'http_' . $status_code;
		}

		$parsed['provider'] = $provider;
		$parsed['model']    = $model;
		$parsed['status']   = $status_code;

		return $parsed;
	}

	/**
	 * Determine whether an error status warrants cross-provider failover.
	 *
	 * @param int    $status HTTP status code (0 on transport/WP_Error).
	 * @param string $error  Error message/code.
	 * @return bool
	 */
	private static function is_failover_eligible_error( int $status, string $error ): bool {
		if ( 0 === $status || in_array( $status, array( 408, 429, 500, 502, 503, 504, 529 ), true ) ) {
			return true;
		}

		return false !== stripos( $error, 'timed out' ) || false !== stripos( $error, 'timeout' );
	}

	/**
	 * Normalize schema types to uppercase for Gemini OpenAPI schema dialect.
	 *
	 * @param array<string, mixed> $schema Schema array.
	 * @return array<string, mixed>
	 */
	private static function normalize_gemini_schema( array $schema ): array {
		$out = array();
		foreach ( $schema as $k => $v ) {
			if ( 'additionalProperties' === $k ) {
				continue;
			}
			if ( 'type' === $k && is_string( $v ) ) {
				$out[ $k ] = strtoupper( $v );
			} elseif ( is_array( $v ) ) {
				$out[ $k ] = self::normalize_gemini_schema( $v );
			} else {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Normalize schema types to lowercase standard JSON Schema (required by Anthropic).
	 *
	 * @param array<string, mixed> $schema Schema array.
	 * @return array<string, mixed>
	 */
	private static function normalize_json_schema( array $schema ): array {
		$out = array();
		foreach ( $schema as $k => $v ) {
			if ( 'type' === $k && is_string( $v ) ) {
				$out[ $k ] = strtolower( $v );
			} elseif ( is_array( $v ) ) {
				$out[ $k ] = self::normalize_json_schema( $v );
			} else {
				$out[ $k ] = $v;
			}
		}
		if ( isset( $out['type'] ) && 'object' === $out['type'] && ! empty( $out['properties'] ) && ! array_key_exists( 'additionalProperties', $out ) ) {
			$out['additionalProperties'] = false;
		}
		return $out;
	}
}
