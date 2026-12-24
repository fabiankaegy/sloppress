<?php

declare( strict_types = 1 );

namespace WordPress\React\Server;

/** What the elements in a `<ViewTransition>` need to know about it. */
final class ViewTransition {
	private int $index = 0;

	public function __construct(
		public readonly string $update,
		public readonly string $enter,
		public readonly string $exit,
		public readonly string $share,
		public readonly string $name,
		public readonly string $auto_name,
	) {}

	/** The one for the content of a `<Suspense>`, which React replaces on its own. */
	public function suspense(): self {
		return new self( $this->update, 'none', 'none', $this->update, $this->auto_name, $this->auto_name );
	}

	public function attributes(): string {
		$html = '';
		if ( 'auto' !== $this->name ) {
			$html = ' vt-name="' . Html::escape( $this->name . ( $this->index ? "_$this->index" : '' ) ) . '"';
			++$this->index;
		}
		$html .= ' vt-update="' . Html::escape( $this->update ) . '"';
		foreach ( array( 'enter', 'exit', 'share' ) as $event ) {
			if ( 'none' !== $this->$event ) {
				$html .= " vt-$event=\"" . Html::escape( $this->$event ) . '"';
			}
		}
		return $html;
	}
}
