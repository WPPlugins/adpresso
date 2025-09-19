<?php
// File: /core/rest/handlers/class-queryhandlerregistry.php
namespace AdPresso\Core\Rest\Handlers;

/**
 * Class QueryHandlerRegistry
 *
 * Manages a collection of QueryHandlerInterface objects and finds the appropriate
 * handler for a given REST API parameter.
 */
final class QueryHandlerRegistry {

	/**
	 * The singleton instance.
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Holds all registered handler instances.
	 * @var QueryHandlerInterface[]
	 */
	private array $handlers = [];

	/**
	 * Private constructor to prevent direct instantiation.
	 */
	private function __construct() {
	}

	/**
	 * Gets the singleton instance of the registry.
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers a new query handler.
	 *
	 * @param QueryHandlerInterface $handler The handler instance to add.
	 * @return void
	 */
	public function register( QueryHandlerInterface $handler ): void {
		$this->handlers[] = $handler;
	}

	/**
	 * Finds the first registered handler that supports the given key and entity type.
	 *
	 * @param string $key The filter or orderby key from the REST request.
	 * @param string $entity_type The entity type being queried.
	 * @return QueryHandlerInterface|null The matching handler, or null if none is found.
	 */
	public function find( string $key, string $entity_type ): ?QueryHandlerInterface {
		foreach ( $this->handlers as $handler ) {
			if ( $handler->supports( $key, $entity_type ) ) {
				return $handler;
			}
		}
		return null;
	}
}
