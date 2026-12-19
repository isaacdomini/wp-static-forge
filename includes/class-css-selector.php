<?php
/**
 * CSS selector to XPath converter (common selector subset).
 *
 * Supports: type, *, #id, .class, [attr], [attr=v], [attr~=v], [attr|=v],
 * [attr^=v], [attr$=v], [attr*=v], case-insensitive flag [attr=v i],
 * descendant, child (>), adjacent sibling (+), general sibling (~),
 * selector groups (comma), and the pseudo-classes :not(), :first-child,
 * :last-child, :only-child, :nth-child(), :nth-last-child(), :nth-of-type(),
 * :first-of-type, :last-of-type, :empty, :root, :checked, :disabled,
 * :enabled. Link/UI pseudo-classes (:link, :visited, :hover, :focus,
 * :active) are ignored. :contains("text") is supported as an extension.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * Converts CSS selectors to XPath 1.0 expressions.
 */
class Css_Selector {

	/**
	 * Cache of converted selectors.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Convert a CSS selector (or group) to XPath.
	 *
	 * @param string $selector CSS selector.
	 * @return string XPath expression.
	 * @throws \InvalidArgumentException When the selector cannot be parsed.
	 */
	public static function to_xpath( $selector ) {
		$selector = trim( (string) $selector );
		if ( '' === $selector ) {
			throw new \InvalidArgumentException( 'Empty selector.' );
		}
		if ( isset( self::$cache[ $selector ] ) ) {
			return self::$cache[ $selector ];
		}
		$paths = array();
		foreach ( self::split_groups( $selector ) as $group ) {
			$paths[] = self::convert_group( $group );
		}
		$xpath                    = implode( ' | ', $paths );
		self::$cache[ $selector ] = $xpath;
		return $xpath;
	}

	/**
	 * Validate a selector, returning an error message or empty string.
	 *
	 * @param string $selector CSS selector.
	 * @return string
	 */
	public static function validate( $selector ) {
		try {
			self::to_xpath( $selector );
			return '';
		} catch ( \Exception $e ) {
			return $e->getMessage();
		}
	}

	/**
	 * Split on top-level commas.
	 *
	 * @param string $selector Selector list.
	 * @return string[]
	 */
	private static function split_groups( $selector ) {
		$groups = array();
		$buf    = '';
		$depth  = 0;
		$quote  = '';
		$len    = strlen( $selector );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $selector[ $i ];
			if ( '' !== $quote ) {
				$buf .= $c;
				if ( '\\' === $c && $i + 1 < $len ) {
					$buf .= $selector[ ++$i ];
				} elseif ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ')' === $c || ']' === $c ) {
				--$depth;
			} elseif ( ',' === $c && 0 === $depth ) {
				$groups[] = trim( $buf );
				$buf      = '';
				continue;
			}
			$buf .= $c;
		}
		$groups[] = trim( $buf );
		foreach ( $groups as $g ) {
			if ( '' === $g ) {
				throw new \InvalidArgumentException( sprintf( 'Invalid selector "%s": empty selector in list.', $selector ) );
			}
		}
		return $groups;
	}

	/**
	 * Tokenize one selector group into compound selectors and combinators.
	 *
	 * @param string $group Selector group.
	 * @return array List of array( 'combinator' => string, 'compound' => string ).
	 */
	private static function tokenize( $group ) {
		$tokens = array();
		$buf    = '';
		$depth  = 0;
		$quote  = '';
		$comb   = '';
		$len    = strlen( $group );

		$flush = static function () use ( &$buf, &$tokens, &$comb ) {
			if ( '' !== $buf ) {
				$tokens[] = array(
					'combinator' => $comb,
					'compound'   => $buf,
				);
				$buf  = '';
				$comb = ' ';
			}
		};

		for ( $i = 0; $i < $len; $i++ ) {
			$c = $group[ $i ];
			if ( '' !== $quote ) {
				$buf .= $c;
				if ( '\\' === $c && $i + 1 < $len ) {
					$buf .= $group[ ++$i ];
				} elseif ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
				$buf  .= $c;
				continue;
			}
			if ( '(' === $c || '[' === $c ) {
				++$depth;
				$buf .= $c;
				continue;
			}
			if ( ')' === $c || ']' === $c ) {
				--$depth;
				$buf .= $c;
				continue;
			}
			if ( 0 === $depth && ( ctype_space( $c ) || '>' === $c || '+' === $c || '~' === $c ) ) {
				$flush();
				if ( ! ctype_space( $c ) ) {
					// Explicit combinator replaces descendant combinator.
					$comb = $c;
				} elseif ( '' === $comb ) {
					$comb = ' ';
				}
				continue;
			}
			$buf .= $c;
		}
		if ( '' !== $quote ) {
			throw new \InvalidArgumentException( sprintf( 'Invalid selector "%s": unclosed quote.', $group ) );
		}
		if ( 0 !== $depth ) {
			throw new \InvalidArgumentException( sprintf( 'Invalid selector "%s": unbalanced brackets.', $group ) );
		}
		$flush();
		if ( empty( $tokens ) ) {
			throw new \InvalidArgumentException( sprintf( 'Invalid selector "%s".', $group ) );
		}
		$last = end( $tokens );
		// A trailing combinator means the selector is incomplete.
		if ( count( $tokens ) > 1 && '' === $buf && preg_match( '/[>+~]\s*$/', $group ) ) {
			throw new \InvalidArgumentException( sprintf( 'Invalid selector "%s": trailing combinator.', $group ) );
		}
		unset( $last );
		return $tokens;
	}

	/**
	 * Convert a single selector group.
	 *
	 * @param string $group Selector group.
	 * @return string
	 */
	private static function convert_group( $group ) {
		$tokens = self::tokenize( $group );
		$path   = '';
		foreach ( $tokens as $index => $token ) {
			$compound = self::convert_compound( $token['compound'], $group );
			$comb     = $token['combinator'];
			if ( 0 === $index ) {
				$path = '//' . $compound['element'];
				if ( '+' === $comb || '~' === $comb ) {
					throw new \InvalidArgumentException( sprintf( 'Invalid selector "%s": leading combinator.', $group ) );
				}
			} elseif ( '>' === $comb ) {
				$path .= '/' . $compound['element'];
			} elseif ( '+' === $comb ) {
				$path .= '/following-sibling::*[1]/self::' . $compound['element'];
			} elseif ( '~' === $comb ) {
				$path .= '/following-sibling::' . $compound['element'];
			} else {
				$path .= '//' . $compound['element'];
			}
			foreach ( $compound['predicates'] as $predicate ) {
				$path .= '[' . $predicate . ']';
			}
		}
		return $path;
	}

	/**
	 * Convert a compound selector (e.g. "div.foo#bar[x=y]:not(.z)").
	 *
	 * @param string $compound Compound.
	 * @param string $group    Whole group for error messages.
	 * @return array { element: string, predicates: string[] }
	 */
	private static function convert_compound( $compound, $group ) {
		$element    = '*';
		$predicates = array();
		$pos        = 0;
		$len        = strlen( $compound );

		if ( preg_match( '/^([a-zA-Z][\w-]*|\*)/', $compound, $m ) ) {
			$element = strtolower( $m[1] );
			$pos     = strlen( $m[1] );
		}

		while ( $pos < $len ) {
			$c = $compound[ $pos ];
			if ( '#' === $c ) {
				if ( ! preg_match( '/#([\w-]+)/A', $compound, $m, 0, $pos ) ) {
					throw new \InvalidArgumentException( sprintf( 'Invalid ID in selector "%s".', $group ) );
				}
				$predicates[] = '@id=' . self::quote( $m[1] );
				$pos         += strlen( $m[0] );
			} elseif ( '.' === $c ) {
				if ( ! preg_match( '/\.([\w-]+)/A', $compound, $m, 0, $pos ) ) {
					throw new \InvalidArgumentException( sprintf( 'Invalid class in selector "%s".', $group ) );
				}
				$predicates[] = self::class_predicate( $m[1] );
				$pos         += strlen( $m[0] );
			} elseif ( '[' === $c ) {
				$end          = self::find_closing( $compound, $pos, '[', ']' );
				$predicates[] = self::attribute_predicate( substr( $compound, $pos + 1, $end - $pos - 1 ), $group );
				$pos          = $end + 1;
			} elseif ( ':' === $c ) {
				if ( ! preg_match( '/::?([a-zA-Z-]+)/A', $compound, $m, 0, $pos ) ) {
					throw new \InvalidArgumentException( sprintf( 'Invalid pseudo in selector "%s".', $group ) );
				}
				$name = strtolower( $m[1] );
				$pos += strlen( $m[0] );
				$arg  = null;
				if ( $pos < $len && '(' === $compound[ $pos ] ) {
					$end = self::find_closing( $compound, $pos, '(', ')' );
					$arg = substr( $compound, $pos + 1, $end - $pos - 1 );
					$pos = $end + 1;
				}
				if ( 0 === strpos( $m[0], '::' ) ) {
					throw new \InvalidArgumentException( sprintf( 'Pseudo-elements are not supported in selector "%s".', $group ) );
				}
				$predicates = array_merge( $predicates, self::pseudo_predicates( $name, $arg, $group ) );
			} else {
				throw new \InvalidArgumentException( sprintf( 'Unexpected "%s" in selector "%s".', $c, $group ) );
			}
		}

		return array(
			'element'    => $element,
			'predicates' => $predicates,
		);
	}

	/**
	 * Find matching closing bracket, respecting quotes.
	 *
	 * @param string $s     String.
	 * @param int    $start Index of opening bracket.
	 * @param string $open  Opening char.
	 * @param string $close Closing char.
	 * @return int Index of closing bracket.
	 */
	private static function find_closing( $s, $start, $open, $close ) {
		$depth = 0;
		$quote = '';
		$len   = strlen( $s );
		for ( $i = $start; $i < $len; $i++ ) {
			$c = $s[ $i ];
			if ( '' !== $quote ) {
				if ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( $open === $c ) {
				++$depth;
			} elseif ( $close === $c ) {
				--$depth;
				if ( 0 === $depth ) {
					return $i;
				}
			}
		}
		throw new \InvalidArgumentException( sprintf( 'Unbalanced "%s" in selector "%s".', $open, $s ) );
	}

	/**
	 * Predicate matching a class name as a whole word.
	 *
	 * @param string $class Class name.
	 * @return string
	 */
	private static function class_predicate( $class ) {
		return 'contains(concat(" ", normalize-space(@class), " "), ' . self::quote( ' ' . $class . ' ' ) . ')';
	}

	/**
	 * Convert an attribute selector body.
	 *
	 * @param string $body  Inside the brackets.
	 * @param string $group Group for errors.
	 * @return string
	 */
	private static function attribute_predicate( $body, $group ) {
		$body = trim( $body );
		if ( ! preg_match( '/^([\w:-]+)\s*(?:([~|^$*]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\'"\]]+))\s*([iIsS])?\s*)?$/', $body, $m ) ) {
			throw new \InvalidArgumentException( sprintf( 'Invalid attribute selector "[%s]" in "%s".', $body, $group ) );
		}
		$attr = strtolower( $m[1] );
		if ( empty( $m[2] ) ) {
			return '@' . $attr;
		}
		$value = '';
		if ( isset( $m[3] ) && '' !== $m[3] ) {
			$value = $m[3];
		} elseif ( isset( $m[4] ) && '' !== $m[4] ) {
			$value = $m[4];
		} elseif ( isset( $m[5] ) ) {
			$value = $m[5];
		}
		$ci  = isset( $m[6] ) && 'i' === strtolower( $m[6] );
		$ref = '@' . $attr;
		if ( $ci ) {
			$ref   = self::lower( $ref );
			$value = strtolower( $value );
		}
		$q = self::quote( $value );

		switch ( $m[2] ) {
			case '=':
				return $ref . '=' . $q;
			case '~=':
				if ( '' === $value ) {
					return 'false()';
				}
				$norm = $ci ? self::lower( 'normalize-space(@' . $attr . ')' ) : 'normalize-space(@' . $attr . ')';
				return 'contains(concat(" ", ' . $norm . ', " "), ' . self::quote( ' ' . $value . ' ' ) . ')';
			case '|=':
				return '(' . $ref . '=' . $q . ' or starts-with(' . $ref . ', ' . self::quote( $value . '-' ) . '))';
			case '^=':
				if ( '' === $value ) {
					return 'false()';
				}
				return 'starts-with(' . $ref . ', ' . $q . ')';
			case '$=':
				if ( '' === $value ) {
					return 'false()';
				}
				$len = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
				return 'substring(' . $ref . ', string-length(' . $ref . ') - ' . ( $len - 1 ) . ') = ' . $q;
			case '*=':
				if ( '' === $value ) {
					return 'false()';
				}
				return 'contains(' . $ref . ', ' . $q . ')';
		}
		throw new \InvalidArgumentException( sprintf( 'Unsupported attribute operator in "%s".', $group ) );
	}

	/**
	 * ASCII lowercase XPath expression.
	 *
	 * @param string $expr Expression.
	 * @return string
	 */
	private static function lower( $expr ) {
		return "translate({$expr}, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')";
	}

	/**
	 * Convert a pseudo-class.
	 *
	 * @param string      $name  Pseudo name.
	 * @param string|null $arg   Argument.
	 * @param string      $group Group for errors.
	 * @return string[]
	 */
	private static function pseudo_predicates( $name, $arg, $group ) {
		switch ( $name ) {
			case 'not':
				if ( null === $arg || '' === trim( $arg ) ) {
					throw new \InvalidArgumentException( sprintf( ':not() requires an argument in "%s".', $group ) );
				}
				$negated = array();
				foreach ( self::split_groups( $arg ) as $sub ) {
					$negated[] = self::negation( $sub, $group );
				}
				return array( 'not(' . implode( ' or ', $negated ) . ')' );
			case 'first-child':
				return array( 'count(preceding-sibling::*)=0' );
			case 'last-child':
				return array( 'count(following-sibling::*)=0' );
			case 'only-child':
				return array( 'count(preceding-sibling::*)=0 and count(following-sibling::*)=0' );
			case 'first-of-type':
				return array( 'not(preceding-sibling::*[name()=name(current())])' );
			case 'last-of-type':
				return array( 'not(following-sibling::*[name()=name(current())])' );
			case 'nth-child':
				return array( self::nth( $arg, 'preceding-sibling::*', $group ) );
			case 'nth-last-child':
				return array( self::nth( $arg, 'following-sibling::*', $group ) );
			case 'nth-of-type':
				return array( self::nth( $arg, 'preceding-sibling::*[name()=name(current())]', $group ) );
			case 'empty':
				return array( 'count(node())=0' );
			case 'root':
				return array( 'not(parent::*)' );
			case 'checked':
				return array( '@checked' );
			case 'disabled':
				return array( '@disabled' );
			case 'enabled':
				return array( 'not(@disabled)' );
			case 'contains':
				$text = trim( (string) $arg );
				if ( strlen( $text ) >= 2 && ( '"' === $text[0] || "'" === $text[0] ) ) {
					$text = substr( $text, 1, -1 );
				}
				return array( 'contains(., ' . self::quote( $text ) . ')' );
			case 'link':
			case 'any-link':
			case 'visited':
			case 'hover':
			case 'focus':
			case 'active':
			case 'focus-within':
			case 'focus-visible':
			case 'scope':
				return array();
		}
		throw new \InvalidArgumentException( sprintf( 'Unsupported pseudo-class ":%s" in selector "%s".', $name, $group ) );
	}

	/**
	 * Build the inner condition for :not(compound).
	 *
	 * @param string $sub   Compound selector.
	 * @param string $group Group for errors.
	 * @return string
	 */
	private static function negation( $sub, $group ) {
		$stripped = preg_replace( '/\[[^\]]*\]|\([^)]*\)|"[^"]*"|\'[^\']*\'/', '', $sub );
		if ( preg_match( '/[\s>+~]/', trim( $stripped ) ) ) {
			throw new \InvalidArgumentException( sprintf( 'Complex selectors inside :not() are not supported in "%s".', $group ) );
		}
		$c          = self::convert_compound( trim( $sub ), $group );
		$conditions = $c['predicates'];
		if ( '*' !== $c['element'] ) {
			array_unshift( $conditions, 'self::' . $c['element'] );
		}
		if ( empty( $conditions ) ) {
			return 'true()';
		}
		return '(' . implode( ' and ', $conditions ) . ')';
	}

	/**
	 * Convert an+b notation.
	 *
	 * @param string|null $arg   Argument.
	 * @param string      $axis  Sibling axis expression to count.
	 * @param string      $group Group for errors.
	 * @return string
	 */
	private static function nth( $arg, $axis, $group ) {
		$arg = strtolower( preg_replace( '/\s+/', '', (string) $arg ) );
		if ( 'odd' === $arg ) {
			$arg = '2n+1';
		} elseif ( 'even' === $arg ) {
			$arg = '2n';
		}
		$count = '(count(' . $axis . ')+1)';
		if ( preg_match( '/^(-?\d+)$/', $arg, $m ) ) {
			return $count . '=' . (int) $m[1];
		}
		if ( preg_match( '/^(-?\d*)n(?:([+-])(\d+))?$/', $arg, $m ) ) {
			if ( '' === $m[1] ) {
				$a = 1;
			} elseif ( '-' === $m[1] ) {
				$a = -1;
			} else {
				$a = (int) $m[1];
			}
			$b = ( isset( $m[3] ) && '' !== $m[3] ) ? ( ( '-' === $m[2] ? -1 : 1 ) * (int) $m[3] ) : 0;
			if ( 0 === $a ) {
				return $count . '=' . $b;
			}
			$diff = '(' . $count . ' - ' . $b . ')';
			$cmp  = $a > 0 ? $diff . '>=0' : $diff . '<=0';
			return '(' . $diff . ' mod ' . $a . ' = 0 and ' . $cmp . ')';
		}
		throw new \InvalidArgumentException( sprintf( 'Invalid nth argument in selector "%s".', $group ) );
	}

	/**
	 * Quote a string literal for XPath 1.0.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function quote( $value ) {
		if ( false === strpos( $value, "'" ) ) {
			return "'" . $value . "'";
		}
		if ( false === strpos( $value, '"' ) ) {
			return '"' . $value . '"';
		}
		$parts = explode( "'", $value );
		$out   = array();
		foreach ( $parts as $i => $part ) {
			if ( $i > 0 ) {
				$out[] = '"\'"';
			}
			if ( '' !== $part ) {
				$out[] = "'" . $part . "'";
			}
		}
		return 'concat(' . implode( ', ', $out ) . ')';
	}
}
