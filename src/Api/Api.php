<?php
/**
 * Lemonway API Base Client
 *
 * @package Lemonway
 */

declare( strict_types = 1 );

namespace Lemonway\Api;

use Lemonway\Gateway\Helper;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Api
 *
 * Base API client for Lemonway API requests. Handles authentication,
 * request construction, and HTTP communication.
 *
 * @version 1.0.0
 * @since   1.0.0
 *
 * @package Lemonway
 */
class Api {

	/**
	 * Current API mode.
	 *
	 * @var string
	 */
	protected $mode = Helper::MODE_LIVE;

	/**
	 * Indicates whether the API is in test mode.
	 *
	 * @var bool
	 */
	protected $test_mode = false;

	/**
	 * URL for API authentication.
	 *
	 * @var string
	 */
	protected $api_auth_url;

	/**
	 * Webkit URL for the API requests.
	 *
	 * @var string
	 */
	protected $api_webkit_url;

	/**
	 * Base URL for the API requests.
	 *
	 * @var string
	 */
	protected $api_base_url;

	/**
	 * Lemonway API version.
	 *
	 * @var string
	 */
	protected $api_version = 'v2';

	/**
	 * Additional request headers for API requests.
	 *
	 * @var array
	 */
	protected $additional_request_header = array();

	/**
	 * Meta key for storing the Lemonway bearer access token.
	 *
	 * @var string
	 */
	protected $bearer_token_key = '_lemonway_bearer_access_token';


	/**
	 * Api constructor.
	 *
	 * Sets mode-specific endpoints and token storage.
	 *
	 * @param string|null $mode Optional mode for the request context.
	 *
	 * @since 1.0.0
	 */
	public function __construct( $mode = null ) {
		$this->mode           = Helper::normalize_mode( $mode );
		$this->test_mode      = Helper::MODE_SANDBOX === $this->mode;
		$config               = Helper::get_mode_config( $this->mode );
		$this->api_auth_url   = $config['auth_url'];
		$this->api_base_url   = Helper::get_api_endpoint( $this->mode );
		$this->api_webkit_url = $config['webkit_url'];

		if ( $this->test_mode ) {
			$this->bearer_token_key = '_lemonway_test_bearer_access_token';
		}
	}

	/**
	 * Constructs a full URL for API requests.
	 *
	 * @param string $path The API path.
	 * @param string $type The URL type: 'base', 'webkit', or default (versioned).
	 *
	 * @return string The full URL.
	 *
	 * @since 1.0.0
	 */
	public function make_url( $path, $type = '' ): string {
		$path = ltrim( $path, '/' );

		if ( 'base' === $type ) {
			$base_url = $this->api_base_url;
		} elseif ( 'webkit' === $type ) {
			$base_url = $this->api_webkit_url;
		} else {
			$base_url = trailingslashit( (string) $this->api_base_url ) . $this->api_version;
		}

		if ( '' === trim( (string) $base_url ) ) {
			return '';
		}

		return trailingslashit( $base_url ) . $path;
	}

	/**
	 * Get the API mode for this client.
	 *
	 * @return string Either sandbox or live.
	 */
	public function get_mode(): string {
		return $this->mode;
	}

	/**
	 * Retrieves the API key.
	 *
	 * @return string The API key.
	 *
	 * @since 1.0.0
	 */
	public function get_api_key(): string {
		return Helper::get_api_key( $this->mode );
	}

	/**
	 * Constructs the headers for an API request.
	 *
	 * @param bool $content_type_json  Whether the content type is JSON.
	 * @param bool $request_with_token Whether to include a bearer token.
	 *
	 * @return array|WP_Error The headers or WP_Error on failure.
	 *
	 * @since 1.0.0
	 */
	public function get_header( bool $content_type_json = true, bool $request_with_token = false ) {
		$content_type = $content_type_json ? 'json' : 'x-www-form-urlencoded';
		$headers      = array( 'Content-Type' => 'application/' . $content_type );

		if ( ! $request_with_token ) {
			$headers['Authorization'] = 'Basic ' . $this->get_api_key();
			$headers['accept']        = 'application/json';
			$headers['Ignorecache']   = true;

			return $headers;
		}

		$access_token = $this->get_bearer_token();

		if ( is_wp_error( $access_token ) ) {
			return $access_token;
		}

		$headers['Authorization']  = 'Bearer ' . $access_token;
		$headers['PSU-IP-Address'] = Helper::get_psu_ip_address( $this->mode );

		return array_merge( $headers, $this->additional_request_header );
	}

	/**
	 * Makes a request with the specified parameters.
	 *
	 * @param array $data The request parameters.
	 *
	 * @return array|WP_Error The response body or WP_Error on failure.
	 *
	 * @since 1.0.0
	 */
	public function make_request( array $data = array() ) {
		$defaults = array(
			'url'                => '',
			'data'               => array(),
			'method'             => 'post',
			'header'             => true,
			'content_type_json'  => true,
			'request_with_token' => true,
		);

		$parsed_args = wp_parse_args( $data, $defaults );

		$header = $parsed_args['header'] === true ? $this->get_header( $parsed_args['content_type_json'], $parsed_args['request_with_token'] ) : array();

		if ( is_wp_error( $header ) ) {
			return $header;
		}

		$args = array(
			'timeout'     => '30',
			'redirection' => '5',
			'httpversion' => '1.0',
			'blocking'    => true,
			'headers'     => $header,
			'cookies'     => array(),
		);

		if ( ! empty( $parsed_args['data'] ) ) {
			$args['body'] = $parsed_args['content_type_json'] ? wp_json_encode( $parsed_args['data'] ) : $parsed_args['data'];
		}

		if ( ! is_string( $parsed_args['url'] ) || '' === trim( $parsed_args['url'] ) ) {
			return new WP_Error( 'lemonway_configuration_error', __( 'Lemonway API endpoint is not configured for this payment mode.', 'lemonway' ) );
		}

		$valid_methods = array( 'get', 'post', 'put', 'delete', 'patch' );
		$method        = strtolower( $parsed_args['method'] );

		$args['method'] = in_array( $method, $valid_methods, true ) ? strtoupper( $method ) : 'POST';
		$response       = wp_remote_request( esc_url_raw( $parsed_args['url'] ), $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'lemonway_request_error', $response->get_error_message() );
		}

		$body     = json_decode( wp_remote_retrieve_body( $response ), true );
		$debug_id = wp_remote_retrieve_header( $response, 'cf-ray' );

		if ( ! is_array( $body ) ) {
			$body = array();
		}

		if ( isset( $body['Error']['Message'] ) ) {
			return new WP_Error( 'lemonway_request_error', $this->error_message( $body['Error']['Message'] ), array( 'lemonway_debug_id' => $debug_id ) );
		}

		if ( isset( $body['code'] ) ) {
			return new WP_Error( 'lemonway_request_error', $this->error_message( $body['message'] ?? '' ), array( 'lemonway_debug_id' => $debug_id ) );
		}

		if ( isset( $body['error']['message'] ) ) {
			return new WP_Error( 'lemonway_request_error', $this->error_message( $body['error']['message'] ), array( 'lemonway_debug_id' => $debug_id ) );
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( ! in_array( (int) $status_code, array( 200, 201, 202, 204 ), true ) ) {
			$error_key = ! empty( $body['message'] ) ? $body['message'] : wp_remote_retrieve_response_message( $response );

			return new WP_Error( 'lemonway_request_error', $this->error_message( $error_key ), array( 'lemonway_debug_id' => $debug_id ) );
		}

		if ( $debug_id ) {
			$body['lemonway_debug_id'] = $debug_id;
		}

		return $body;
	}

	/**
	 * Retrieves the bearer token from transient or creates a new one.
	 *
	 * @return WP_Error|string The bearer token or WP_Error on failure.
	 *
	 * @since 1.0.0
	 */
	public function get_bearer_token() {
		$access_token = get_transient( $this->bearer_token_key );

		if ( false !== $access_token && '' !== $access_token ) {
			return $access_token;
		}

		$access_token = $this->create_bearer_token();

		if ( is_wp_error( $access_token ) ) {
			return $access_token;
		}

		return $access_token;
	}

	/**
	 * Creates a new bearer token.
	 *
	 * @return WP_Error|string The bearer token or WP_Error on failure.
	 *
	 * @since 1.0.0
	 */
	public function create_bearer_token() {
		$args = array(
			'url'                => $this->api_auth_url,
			'method'             => 'post',
			'request_with_token' => false,
			'content_type_json'  => false,
			'data'               => array( 'grant_type' => 'client_credentials' ),
		);

		$response = $this->make_request( $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['access_token'] ) ) {
			return new WP_Error( 'lemonway_request_error', __( 'Failed to get access token from Lemonway.', 'lemonway' ) );
		}

		$expires_in = ! empty( $response['expires_in'] ) ? (int) $response['expires_in'] : 3600;
		set_transient( $this->bearer_token_key, $response['access_token'], max( 60, $expires_in - 60 ) );

		return $response['access_token'];
	}

	/**
	 * Map known API error codes/messages to user-friendly strings.
	 *
	 * @param string|null $key Error key.
	 *
	 * @return string
	 *
	 * @since 1.0.0
	 */
	public function error_message( $key = null ) {
		$errors = array(
			'Forbidden'                               => __( "We're having trouble connecting right now. Please reload the page and try again.", 'lemonway' ),
			'Not Found'                               => __( 'Please reload and try later.', 'lemonway' ),
			"The requested resource with API version '2' does not support HTTP method 'GET'." => __( 'Please reload and try later.', 'lemonway' ),
			'AMOUNT NOT ALLOWED'                      => __( 'Amount not allowed', 'lemonway' ),
			'Incorrect URL address format '           => __( 'Invalid Website URL', 'lemonway' ),
			'Amount higher than your account balance' => __( 'Amount higher than your account balance', 'lemonway' ),
			'The transaction status does not allow this operation.' => __( 'This transaction cannot be refunded in its current status.', 'lemonway' ),
		);

		if ( ! is_scalar( $key ) ) {
			return __( 'An unknown error occurred.', 'lemonway' );
		}

		$key = (string) $key;

		if ( '' !== $key && array_key_exists( $key, $errors ) ) {
			return $errors[ $key ];
		}

		return '' !== $key ? sanitize_text_field( $key ) : __( 'An unknown error occurred.', 'lemonway' );
	}
}
