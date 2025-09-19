<?php

namespace AdPresso\Infrastructure;

/**
 * Abstract Assets Registry class.
 * TODO: Check that everything is in the new Asset-class and then remove this method.
 */
abstract class Assets_Registry {

	/**
	 * @return string
	 */
	abstract public function get_base_url(): string;

	/**
	 * @return string
	 */
	abstract public function get_prefix(): string;

	/**
	 * @return string
	 */
	abstract public function get_version(): string;

	/**
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ], 0 );
		add_action( 'admin_enqueue_scripts', [ $this, 'register_assets' ], 0 );
	}

	/**
	 * @return void
	 */
	public function register_assets(): void {
		$this->register_styles();
		$this->register_scripts();
	}

	/**
	 * @return void
	 */
	public function register_scripts(): void {
	}

	/**
	 * @return void
	 */
	public function register_styles(): void {
	}

	/**
	 * @param $name
	 * @param $arguments
	 *
	 * @return mixed|void
	 */
	public function __call( $name, $arguments ) {

		if ( preg_match( '/^(enqueue|dequeue|register|deregister|is|inline)_(script|style)$/', $name, $matches ) ) {
			$action = $matches[1];
			$type   = $matches[2];
			$handle = $this->prefix_it( $arguments[0] );
			$func   = $this->resolve_function( $action . '_' . $type );

			$func_args = [ $handle ];

			switch ( $action ) {
				case 'register':
					$func_args[] = $this->resolve_url( $arguments[1] );
					$func_args[] = $arguments[2] ?? [];
					$func_args[] = $arguments[3] ?? $this->get_version();
					$func_args[] = $arguments[4] ?? ( 'script' === $type ? true : 'all' );
					break;

				case 'is':
					$func_args[] = $arguments[1] ?? 'enqueued';
					break;

				case 'inline':
					$func_args[] = $arguments[1] ?? '';
					if ( 'script' === $type ) {
						$func_args[] = $arguments[2] ?? 'after';
					}
					break;
			}

			return call_user_func_array( $func, $func_args );
		}
	}

	/**
	 * @param string $handle
	 *
	 * @return string
	 */
	public function prefix_it( string $handle ): string {
		return $this->get_prefix() . '-' . $handle;
	}

	/**
	 * @param string $src
	 *
	 * @return string
	 */
	private function resolve_url( string $src ): string {
		if ( preg_match( '/^(https?:)?\/\//', $src ) ) {
			return $src;
		}

		return rtrim( $this->get_base_url(), '/' ) . '/' . ltrim( $src, '/' );
	}

	/**
	 * @param string $name
	 *
	 * @return string
	 */
	private function resolve_function( string $name ): string {
		$map = [
			'is_script'     => 'script_is',
			'is_style'      => 'style_is',
			'inline_script' => 'add_inline_script',
			'inline_style'  => 'add_inline_style',
		];

		return 'wp_' . ( $map[ $name ] ?? $name );
	}
}
