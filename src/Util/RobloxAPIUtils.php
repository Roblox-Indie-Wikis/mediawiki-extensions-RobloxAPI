<?php
/**
 * @license GPL-2.0-or-later
 *
 * @file
 */

namespace MediaWiki\Extension\RobloxAPI\Util;

use LogicException;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\Html\Html;
use MediaWiki\Json\FormatJson;
use MediaWiki\Language\MessageLocalizer;
use MediaWiki\Message\Message;
use MediaWiki\Parser\Parser;
use MediaWiki\Utils\UrlUtils;
use StatusValue;
use stdClass;
use Wikimedia\Message\MessageSpecifier;
use Wikimedia\Message\MessageValue;

/**
 * Provides utilities for working with the Roblox API.
 */
class RobloxAPIUtils {

	public const CONSTRUCTOR_OPTIONS = [
		RobloxAPIConstants::ConfShowPlainErrors,
	];

	public function __construct(
		private ServiceOptions $options,
		private readonly UrlUtils $urlUtils,
	) {
		$this->options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	/**
	 * Verifies that a URL is a Roblox CDN URL
	 * @param string $url The URL to verify
	 */
	public function verifyIsRobloxCdnUrl( string $url ): bool {
		$urlParts = $this->urlUtils->parse( $url );

		return $urlParts !== null
			&& !isset( $urlParts['port'] )
			&& !isset( $urlParts['query'] )
			&& !isset( $urlParts['fragment'] )
			&& $urlParts['scheme'] === 'https'
			&& preg_match( "/^[a-zA-Z0-9]{2}\.rbxcdn\.com$/", $urlParts['host'] )
			&& preg_match( "/[0-9A-Za-z\-\/]*\.(png|webp)?$/", $urlParts['path'] );
	}

	/**
	 * Decides whether a result should be returned as JSON
	 * @param mixed $value The value to check
	 */
	public function shouldReturnJson( mixed $value ): bool {
		return $value instanceof stdClass || is_array( $value );
	}

	/**
	 * Creates a JSON result
	 * @param mixed $jsonObject The JSON object
	 * @param array<string, mixed> $optionalArgs The optional arguments
	 */
	public function createJsonResult( mixed $jsonObject, array $optionalArgs ): string {
		$pretty = strtolower( $optionalArgs['pretty'] ?? '' ) === 'true';

		// only return the value of json_key in the JSON object
		if ( ( is_object( $jsonObject ) || is_array( $jsonObject ) ) && isset( $optionalArgs['json_key'] ) ) {
			$jsonObject = $this->getJsonKey( $jsonObject, $optionalArgs['json_key'] );

			if ( !is_object( $jsonObject ) && !is_array( $jsonObject ) ) {
				return $jsonObject ?? 'null';
			}
		}

		return FormatJson::encode( $jsonObject, $pretty );
	}

	/**
	 * Get a JSON key from a JSON object. This accepts recursively nested keys using '->' as a separator.
	 * @param stdClass|array|mixed|null $jsonObject The JSON object
	 * @param array<string|int> $jsonKey The JSON key
	 * @return stdClass|mixed|null
	 */
	public function getJsonKey( mixed $jsonObject, array $jsonKey ): mixed {
		if ( !is_object( $jsonObject ) && !is_array( $jsonObject ) ) {
			return null;
		}

		$value = $jsonObject;
		foreach ( $jsonKey as $keyPart ) {
			if ( is_object( $value ) ) {
				if ( !property_exists( $value, $keyPart ) ) {
					return null;
				}
				$value = $value->{$keyPart};
			} elseif ( is_array( $value ) ) {
				if ( !array_key_exists( $keyPart, $value ) ) {
					return null;
				}
				$value = $value[$keyPart];
			} else {
				return null;
			}
		}

		return $value;
	}

	/**
	 * @return string Wikitext
	 */
	public function formatStatusValue( StatusValue $status, MessageLocalizer|Parser $localizer ): string {
		if ( $status->isGood() ) {
			throw new LogicException( __METHOD__ . ' should only be called for bad StatusValues!' );
		}

		if ( $localizer instanceof MessageLocalizer ) {
			$localizerCallback = $localizer->msg( ... );
		} else {
			// Parser::msg doesn't implement MessageLocalizer and only supports strings and not MessageSpecifiers...
			// TODO This is be fixed on 1.47+
			$localizerCallback = static fn ( MessageSpecifier $msg ): Message => wfMessage( $msg )
				->inLanguage( $localizer->getTargetLanguage() )
				->page( $localizer->getPage() );
		}

		$result = '';

		foreach ( $status->getMessages() as $msg ) {
			$message = $localizerCallback( $msg )->plain();

			$result .= $this->options->get( RobloxAPIConstants::ConfShowPlainErrors )
				? $message
				: Html::errorBox( $message, className: 'mw-robloxapi-error' );
		}

		return $result;
	}

	public static function transformValueForError( string $value ): string|MessageValue {
		if ( $value !== '' ) {
			return wfEscapeWikiText( $value );
		} else {
			return new MessageValue( 'robloxapi-arg-empty-value-placeholder' );
		}
	}

	/**
	 * @internal
	 * @codeCoverageIgnore Internal code used for testing only
	 *
	 * @param array<string,mixed> $defaults
	 */
	public function overrideOptions( array $defaults ): void {
		$this->options = new ServiceOptions( self::CONSTRUCTOR_OPTIONS, $defaults );
	}

}
