<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** A `FormData`. */
final class FormData extends Obj {
	/** @param list<array{0: string, 1: mixed}> $entries The names and values, in order. A value is a string or a file. */
	public function __construct( public array $entries = array(), ?Obj $proto = null ) {
		$this->props = array();
		$this->proto = $proto ?? Realm::$form_data ??= Realm::formData();
	}

	public function className(): string {
		return 'FormData';
	}

	/** Returns the first value with a name. */
	public function first( string $name ): mixed {
		foreach ( $this->entries as [ $key, $value ] ) {
			if ( $key === $name ) {
				return $value;
			}
		}
		return null;
	}
}
