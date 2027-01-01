<?php
/**
 * Embedding generation model for OpenAI-compatible endpoints.
 *
 * @since 1.2.5
 * @package rtCamp\AIProviderUniversalOpenAI
 */

declare( strict_types=1 );

namespace rtCamp\AIProviderUniversalOpenAI\Models;

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Embedding;
use WordPress\AiClient\Results\DTO\EmbeddingResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use rtCamp\AIProviderUniversalOpenAI\Provider\OpenAiCompatibleProvider;
use rtCamp\AIProviderUniversalOpenAI\Settings\OpenAiCompatibleSettings;

/**
 * Class OpenAiCompatibleEmbeddingGenerationModel.
 *
 * Generates embedding vectors via OpenAI-compatible /embeddings endpoints
 * (OpenAI, OpenRouter, Ollama, LM Studio, LiteLLM, etc.).
 *
 * @since 1.2.5
 *
 * @phpstan-type EmbeddingData array{embedding?: list<float|int>, index?: int}
 * @phpstan-type UsageData array{prompt_tokens?: int, total_tokens?: int}
 * @phpstan-type ResponseData array{id?: string, data?: list<EmbeddingData>, usage?: UsageData}
 */
class OpenAiCompatibleEmbeddingGenerationModel extends AbstractApiBasedModel implements
	EmbeddingGenerationModelInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.2.5
	 *
	 * @param array $inputs The inputs to embed, one embedding generated per input.
	 * @phpstan-param list<\WordPress\AiClient\Messages\DTO\MessagePart> $inputs
	 * @return \WordPress\AiClient\Results\DTO\EmbeddingResult Result containing one embedding per input, in input order.
	 *
	 * @throws \WordPress\AiClient\Common\Exception\InvalidArgumentException When the inputs or custom options are invalid.
	 * @throws \WordPress\AiClient\Providers\Http\Exception\ResponseException When the endpoint returns an invalid response payload.
	 */
	public function generateEmbeddingResult( array $inputs ): EmbeddingResult {
		$params = $this->prepareGenerateEmbeddingsParams( $inputs );

		$request = new Request(
			HttpMethodEnum::POST(),
			OpenAiCompatibleProvider::url( 'embeddings' ),
			[ 'Content-Type' => 'application/json' ],
			$params,
			$this->prepareRequestOptions()
		);

		$request  = $this->getRequestAuthentication()->authenticateRequest( $request );
		$response = $this->getHttpTransporter()->send( $request );
		ResponseUtil::throwIfNotSuccessful( $response );

		return $this->parseResponseToEmbeddingResult( $response );
	}

	/**
	 * Prepares parameters for the OpenAI-compatible /embeddings endpoint.
	 *
	 * @since 1.2.5
	 *
	 * @param array $inputs The inputs to generate embeddings for.
	 * @phpstan-param list<\WordPress\AiClient\Messages\DTO\MessagePart> $inputs
	 * @return array<string, mixed> The parameters for the API request.
	 *
	 * @throws \WordPress\AiClient\Common\Exception\InvalidArgumentException When inputs or custom options are invalid.
	 */
	protected function prepareGenerateEmbeddingsParams( array $inputs ): array {
		if ( ! $this->is_list( $inputs ) ) {
			throw new \WordPress\AiClient\Common\Exception\InvalidArgumentException( 'Embedding input must be provided as a list of message parts.' );
		}

		if ( empty( $inputs ) ) {
			throw new \WordPress\AiClient\Common\Exception\InvalidArgumentException( 'The API requires at least one prompt.' );
		}

		$texts = [];
		foreach ( $inputs as $index => $part ) {
			if ( ! $part instanceof MessagePart ) {
				throw new \WordPress\AiClient\Common\Exception\InvalidArgumentException(
					sprintf( 'Embedding input at index %d must be a MessagePart.', (int) $index )
				);
			}

			if ( ! $part->getType()->isText() ) {
				throw new \WordPress\AiClient\Common\Exception\InvalidArgumentException(
					sprintf( 'OpenAI-compatible embedding input at index %d must be a text part.', (int) $index )
				);
			}

			$text = $part->getText();
			if ( null === $text || '' === trim( $text ) ) {
				throw new \WordPress\AiClient\Common\Exception\InvalidArgumentException(
					sprintf( 'OpenAI-compatible embedding input at index %d must contain non-empty text.', (int) $index )
				);
			}

			$texts[] = $text;
		}

		$params = [
			'model' => $this->resolve_model_id(),
			'input' => $texts,
		];

		// Only pass dimensions when explicitly requested, as some backends reject it.
		$dimensions = $this->getConfig()->getDimensions();
		if ( null !== $dimensions ) {
			$params['dimensions'] = $dimensions;
		}

		foreach ( $this->getConfig()->getCustomOptions() as $key => $value ) {
			if ( isset( $params[ $key ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message only.
				throw new \WordPress\AiClient\Common\Exception\InvalidArgumentException(
					sprintf(
						'The custom option "%s" conflicts with an existing parameter.',
						(string) $key
					)
				);
			}

			$params[ $key ] = $value;
		}

		/**
		 * Filters the embedding generation request parameters.
		 *
		 * @since 1.2.5
		 *
		 * @param array<string, mixed> $params The prepared API parameters.
		 */
		$params = apply_filters( 'ai_provider_for_universal_openai_api_embedding_generation_params', $params );

		return apply_filters( 'openai_compatible_embedding_generation_params', $params );
	}

	/**
	 * Parses the response from the /embeddings endpoint into an EmbeddingResult.
	 *
	 * @since 1.2.5
	 *
	 * @param \WordPress\AiClient\Providers\Http\DTO\Response $response The HTTP response.
	 * @return \WordPress\AiClient\Results\DTO\EmbeddingResult The parsed embedding result.
	 *
	 * @throws \WordPress\AiClient\Providers\Http\Exception\ResponseException When the response cannot be parsed.
	 */
	protected function parseResponseToEmbeddingResult( Response $response ): EmbeddingResult {
		/** @var ResponseData|null $response_data */
		$response_data = $response->getData();
		if ( ! is_array( $response_data ) ) {
			throw \WordPress\AiClient\Providers\Http\Exception\ResponseException::fromInvalidData(
				$this->providerMetadata()->getName(),
				'body',
				'Response is not a JSON object.'
			);
		}

		if ( ! isset( $response_data['data'] ) || empty( $response_data['data'] ) ) {
			throw \WordPress\AiClient\Providers\Http\Exception\ResponseException::fromMissingData( $this->providerMetadata()->getName(), 'data' );
		}

		if ( ! is_array( $response_data['data'] ) || ! $this->is_list( $response_data['data'] ) ) {
			throw \WordPress\AiClient\Providers\Http\Exception\ResponseException::fromInvalidData(
				$this->providerMetadata()->getName(),
				'data',
				'The value must be an indexed array.'
			);
		}

		$items = $response_data['data'];

		// Preserve input order when providers include numeric index fields.
		$has_indices = true;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['index'] ) || ! is_numeric( $item['index'] ) ) {
				$has_indices = false;
				break;
			}
		}
		if ( $has_indices ) {
			usort(
				$items,
				static function ( array $a, array $b ): int {
					return (int) ( $a['index'] ?? 0 ) <=> (int) ( $b['index'] ?? 0 );
				}
			);
		}

		$embeddings = [];
		foreach ( $items as $index => $embedding_data ) {
			if (
				! is_array( $embedding_data ) ||
				! isset( $embedding_data['embedding'] ) ||
				! is_array( $embedding_data['embedding'] )
			) {
				throw \WordPress\AiClient\Providers\Http\Exception\ResponseException::fromInvalidData(
					$this->providerMetadata()->getName(),
					"data[{$index}].embedding",
					'The value must be an embedding vector.'
				);
			}

			$vector = array_values( array_map( 'floatval', $embedding_data['embedding'] ) );
			if ( empty( $vector ) ) {
				throw \WordPress\AiClient\Providers\Http\Exception\ResponseException::fromInvalidData(
					$this->providerMetadata()->getName(),
					"data[{$index}].embedding",
					'The embedding vector must not be empty.'
				);
			}

			$embeddings[] = new Embedding(
				$vector,
				count( $vector )
			);
		}

		$usage           = isset( $response_data['usage'] ) && is_array( $response_data['usage'] ) ? $response_data['usage'] : [];
		$prompt_tokens   = isset( $usage['prompt_tokens'] ) && is_numeric( $usage['prompt_tokens'] ) ? (int) $usage['prompt_tokens'] : 0;
		$total_tokens    = isset( $usage['total_tokens'] ) && is_numeric( $usage['total_tokens'] ) ? (int) $usage['total_tokens'] : $prompt_tokens;
		$token_usage     = new TokenUsage( $prompt_tokens, 0, $total_tokens );
		$additional_data = $response_data;
		unset( $additional_data['id'], $additional_data['data'], $additional_data['usage'] );

		$id = isset( $response_data['id'] ) && is_string( $response_data['id'] ) ? $response_data['id'] : '';

		return new EmbeddingResult(
			$id,
			$embeddings,
			count( $embeddings[0]->getValues() ),
			$token_usage,
			$this->providerMetadata(),
			$this->metadata(),
			$additional_data
		);
	}

	/**
	 * Resolves the model ID to send in the embedding request.
	 *
	 * @since 1.2.5
	 *
	 * @return string The model identifier.
	 */
	protected function resolve_model_id(): string {
		$model_id = $this->metadata()->getId();
		if ( '' !== $model_id && 'default' !== $model_id ) {
			return $model_id;
		}

		$selected_model = OpenAiCompatibleSettings::get_selected_embedding_model();
		return '' !== $selected_model ? $selected_model : $model_id;
	}

	/**
	 * Prepares request options with a generous timeout for local model warm-up.
	 *
	 * @since 1.2.5
	 *
	 * @return \WordPress\AiClient\Providers\Http\DTO\RequestOptions
	 */
	private function prepareRequestOptions(): RequestOptions {
		$existing      = $this->getRequestOptions();
		$options_array = null !== $existing ? $existing->toArray() : [];

		if ( ! isset( $options_array['timeout'] ) ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Local model warm-up can exceed the default HTTP timeout.
			$options_array['timeout'] = 180.0;
		}

		return RequestOptions::fromArray( $options_array );
	}

	/**
	 * Polyfill-safe replacement for PHP 8.1 array_is_list() to ensure PHP 7.4 compatibility.
	 *
	 * @since 1.2.5
	 *
	 * @param array<mixed> $arr Array to check.
	 * @return bool True if the array is a 0-indexed sequential list.
	 */
	private function is_list( array $arr ): bool {
		if ( function_exists( 'array_is_list' ) ) {
			return array_is_list( $arr );
		}

		if ( [] === $arr ) {
			return true;
		}

		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}
