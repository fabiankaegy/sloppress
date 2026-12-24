<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/**
 * Describes a class of JavaScript, such as `Map`. `Realm` creates its constructor and its prototype.
 *
 * Methods and getters are static methods, which get `this` and then the arguments. A subclass can also have:
 *
 * - `make( Obj $target, ...$arguments )`, which runs for `new`. `$target` is `new.target`.
 * - `convert( $self, ...$arguments )`, which runs for calls without `new`.
 */
abstract class Builtin {
	/** The `length` of the constructor. */
	public const LENGTH = 0;

	/** @var array<string, int> The number of arguments of each method, by name. */
	public const METHODS = array();

	/** @var array<string, int> If a method has the same name, the PHP method of the static one starts with `static`. */
	public const STATIC_METHODS = array();

	/** @var list<string> */
	public const GETTERS = array();

	/** @var list<string> Getters that also have a setter, which is the method `setName()`. */
	public const SETTERS = array();

	/** @var array<string, string> Names of well-known symbols, and the methods that they are another name of. */
	public const SYMBOLS = array();

	/** The `Symbol.toStringTag`. */
	public const TAG = null;

	/** Whether it is from the web platform, where members are enumerable. */
	public const IS_WEB = false;
}
