<?php

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\ContentHandler;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\WikiPage;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Storage\EditResult;
use MediaWiki\User\User;
use MediaWiki\User\UserIdentity;

class StandardWikitext {

	public static function onGetDoubleUnderscoreIDs( array &$ids ) {
		$ids[] = 'NOSTANDARDWIKITEXT';
	}

	public static function onPageSaveComplete( WikiPage $wikiPage, UserIdentity $user, string $summary, int $flags, RevisionRecord $revisionRecord, EditResult $editResult ): void {
		// Prevent infinite loops
		$config = MediaWikiServices::getInstance()->getMainConfig();
		$account = $config->get( 'StandardWikitextAccount' );
		if ( $user->getName() === $account ) {
			return;
		}

		// Guard against edge case
		$parserOutput = $wikiPage->getParserOutput();
		if ( !$parserOutput ) {
			return;
		}

		// Don't fix pages that are explicitly marked so
		if ( $parserOutput->getPageProperty( 'NOSTANDARDWIKITEXT' ) !== null ) {
			return;
		}

		// If a user tries to revert an edit done by this script, don't insist
		if ( $editResult->isRevert() ) {
			return;
		}

		// Only fix wikitext pages
		$content = $wikiPage->getContent();
		if ( !( $content instanceof WikitextContent ) ) {
			return;
		}

		// Don't fix redirects
		$title = $wikiPage->getTitle();
		if ( $title->isRedirect() ) {
			return;
		}

		// Only fix in configured namespaces
		$namespace = $title->getNamespace();
		$namespaces = $config->get( 'StandardWikitextNamespaces' );
		if ( !in_array( $namespace, $namespaces ) ) {
			return;
		}

		// Fix the wikitext and check if anything changed
		$wikitext = $content->getText();
		$fixed = self::fixWikitext( $wikitext );
		if ( $fixed === $wikitext ) {
			return;
		}

		// Save the fixed wikitext
		self::saveWikitext( $fixed, $wikiPage );
	}

	public static function saveWikitext( string $wikitext, WikiPage $wikiPage ): void {
		$config = MediaWikiServices::getInstance()->getMainConfig();
		$account = $config->get( 'StandardWikitextAccount' );
		$user = User::newSystemUser( $account );
		$updater = $wikiPage->newPageUpdater( $user );
		$title = $wikiPage->getTitle();
		$content = ContentHandler::makeContent( $wikitext, $title );
		$updater->setContent( 'main', $content );
		$summary = wfMessage( 'standardwikitext-summary' )->inContentLanguage()->text();
		$comment = CommentStoreComment::newUnsavedComment( $summary );
		$updater->saveRevision( $comment, EDIT_SUPPRESS_RC | EDIT_FORCE_BOT | EDIT_MINOR | EDIT_INTERNAL );
	}

	public static function fixWikitext( string $wikitext ): string {
		// Mask special elements
		$elements = array_merge(
			self::getElements( '<pre', '</pre>', $wikitext ),
			self::getElements( '<syntaxhighlight', '</syntaxhighlight>', $wikitext ),
			self::getElements( '<nowiki>', '</nowiki>', $wikitext ),
			self::getElements( '<html>', '</html>', $wikitext )
		);
		$wikitext = self::maskElements( $elements, $wikitext, 'special' );

		$wikitext = self::fixLists( $wikitext );
		$wikitext = self::fixTemplates( $wikitext );
		$wikitext = self::fixTables( $wikitext );
		$wikitext = self::fixLinks( $wikitext );
		$wikitext = self::fixGalleries( $wikitext );
		$wikitext = self::fixReferences( $wikitext );
		$wikitext = self::fixSections( $wikitext );
		$wikitext = self::fixCategories( $wikitext );
		$wikitext = self::fixSpacing( $wikitext );

		// Restore special elements
		$wikitext = self::unmaskElements( $elements, $wikitext, 'special' );

		return $wikitext;
	}

	public static function fixTemplates( string $wikitext ): string {
		$templates = self::getElements( '{{', '}}', $wikitext );
		foreach ( $templates as $template ) {

			// Save the original wikitext to replace it later
			$original = $template;

			// Remove outer braces
			$template = preg_replace( '/^\{\{/', '', $template );
			$template = preg_replace( '/\}\}$/', '', $template );

			// Mask nested elements that may contain pipes to prevent havoc
			$elements = array_merge(
				self::getElements( '{{', '}}', $template ),
				self::getElements( '{|', '|}', $template ),
				self::getElements( '[[', ']]', $template ),
				self::getElements( '<gallery', '</gallery>', $template )
			);
			$template = self::maskElements( $elements, $template );

			// Get the template parts
			$params = explode( '|', $template );
			$params = array_map( 'trim', $params );
			$title = array_shift( $params );

			// Fix title
			$title = str_replace( '_', ' ', $title );
			$title = preg_replace( '/^Template: */i', '', $title );

			// Decide if the format should be block or inline
			$block = strpos( $template, "\n|" );

			// Force capitalization in block templates
			if ( $block ) {
				$title = ucfirst( $title );
			}

			// Rebuild the template
			$template = $title;
			foreach ( $params as $param ) {
				$parts = explode( '=', $param, 2 );
				$parts = array_map( 'trim', $parts );
				if ( count( $parts ) === 2 ) {
					$key = $parts[0];
					$value = $parts[1];
					if ( $value === '' ) {
						continue;
					}
					// Restore newlines before lists
					$value = preg_replace( "/^([*#])/", "\n$1", $value );
					$template .= $block ? "\n| $key = $value" : "|$key=$value";
				} else {
					$value = $parts[0];
					// Restore newlines before lists
					$value = preg_replace( "/^([*#])/", "\n$1", $value );
					$template .= $block ? "\n| $value" : "|$value";
				}
			}

			if ( $block && $template !== $title ) {
				$template .= "\n";
			}

			// Restore masked subelements
			$template = self::unmaskElements( $elements, $template );

			// Restore outer braces
			$template = '{{' . $template . '}}';

			// Replace the original wikitext for the fixed one
			$wikitext = str_replace( $original, $template, $wikitext );
		}
		return $wikitext;
	}

	public static function fixTables( string $wikitext ): string {
		$tables = self::getElements( "{|", "\n|}", $wikitext );
		foreach ( $tables as $table ) {

			// Save the original wikitext to replace it later
			$original = $table;

			// Flatten the table
			$table = preg_replace( "/\!\!/", "\n!", $table );
			$table = preg_replace( "/\|\|/", "\n|", $table );

			// Add leading spaces

			// Headers
			$table = preg_replace( "/^!([^ \n])/m", "! $1", $table );

			// Captions
			$table = preg_replace( "/^\|\+([^ \n])/m", "|+ $1", $table );

			// Newrows
			$table = preg_replace( "/^\|-([^ \n])/m", "|- $1", $table );

			// Cells
			$table = preg_replace( "/^\|([^ \n}+-])/m", "| $1", $table );

			// Remove empty captions
			$table = preg_replace( "/^\|\+ *\n/m", '', $table );

			// Remove newrow after caption
			$table = preg_replace( "/^(\|\+[^\n]+)\n\|\-/m", "$1", $table );

			// Remove bold from captions
			$table = preg_replace( "/^\|\+ *'''(.*)'''/m", "|+ $1", $table );

			// Remove bold from headers
			$table = preg_replace( "/^! *'''(.*)'''/m", "! $1", $table );

			// Fix pseudo-headers
			$table = preg_replace( "/^\| *'''(.*)'''/m", "! $1", $table );

			// Remove leading newrow
			$table = preg_replace( "/^(\{\|[^\n]*\n)\|\-\n/", "$1", $table );

			// Remove trailing newrow
			$table = preg_replace( "/\n\|\-\n\|\}$/", "\n|}", $table );

			// Replace the original wikitext for the fixed one
			$wikitext = str_replace( $original, $table, $wikitext );
		}
		return $wikitext;
	}

	public static function fixLinks( string $wikitext ): string {
		$links = self::getElements( '[[', ']]', $wikitext );
		foreach ( $links as $link ) {

			// Save the original wikitext to replace it later
			$original = $link;

			// Remove the outer braces
			$link = preg_replace( '/^\[\[/', '', $link );
			$link = preg_replace( '/\]\]$/', '', $link );

			// Mask subelements that may contain pipes
			$elements = array_merge(
				self::getElements( '{{', '}}', $link ),
				self::getElements( '[[', ']]', $link )
			);
			$link = self::maskElements( $elements, $link );

			$params = explode( '|', $link );
			$title = array_shift( $params );

			// Fix fake external link
			// @todo Make more robust
			if ( preg_match( '#^https?://#', $title ) ) {
				$link = "[$link]";
				$wikitext = str_replace( $original, $link, $wikitext );
				continue;
			}

			// [[Fo%C3%B3]] → [[Foó]]
			$title = rawurldecode( $title );

			// [[foo_bar]] → [[foo bar]]
			$title = str_replace( '_', ' ', $title );

			// [[ foo ]] → [[foo]]
			$title = trim( $title );

			// [[image: Foo.jpg]] → [[File:Foo.jpg]]
			$title = preg_replace( '/^Image: */i', 'File:', $title );

			// @todo i18n
			$namespaces = [
				'Talk',
				'User',
				'User talk',
				'Project',
				'Project talk',
				'File',
				'File talk',
				'MediaWiki',
				'MediaWiki talk',
				'Template',
				'Template talk',
				'Help',
				'Help talk',
				'Category',
				'Category talk',
				'Media',
				'Special'
			];

			// [[category: foo]] → [[Category:Foo]]
			$title = preg_replace_callback( '/^(' . implode( '|', $namespaces ) . '): *(.+)$/i', static function ( $matches ) {
					$namespace = $matches[1];
					$namespace = ucfirst( $namespace );
					$pagename = $matches[2];
					$pagename = ucfirst( $pagename );
					return $namespace . ':' . $pagename;
			}, $title );

			// File link: [[File:Foo.jpg|thumb|Caption.]]
			if ( preg_match( '/^File:/', $title ) ) {
				$link = $title;
				foreach ( $params as $param ) {
					$parts = explode( '=', $param, 2 );
					$parts = array_map( 'trim', $parts );
					if ( count( $parts ) === 2 ) {
						$key = $parts[0];
						$value = $parts[1];
						if ( $value === '' ) {
							continue;
						}
						$link .= "|$key=$value";
					} else {
						$value = $parts[0];
						if ( $value === 'right' && in_array( 'thumb', $params ) ) {
							continue;
						}
						$link .= "|$value";
					}
				}

			// Link with alternative text: [[Title|text]]
			} elseif ( $params ) {
				$text = $params[0];

				// [[Foo| bar ]] → [[Foo|bar]]
				$text = trim( $text );

				// [[foo|bar]] → [[Foo|bar]]
				$title = ucfirst( $title );

				// [[Foo|foo]] → [[foo]]
				if ( lcfirst( $title ) === $text ) {
					$link = $text;

				// [[Foo|bar]]
				} else {
					$link = "$title|$text";
				}

			// Plain [[link]]
			} else {
				$link = $title;
			}

			// Unmask subelements
			$link = self::unmaskElements( $elements, $link );

			// Restore outer braces
			$link = "[[$link]]";

			// Replace the original wikitext for the fixed one
			$wikitext = str_replace( $original, $link, $wikitext );
		}
		return $wikitext;
	}

	public static function fixGalleries( string $wikitext ): string {
		$galleries = self::getElements( '<gallery', '</gallery>', $wikitext );
		foreach ( $galleries as $gallery ) {

			// Save the original wikitext to replace it later
			$original = $gallery;

			// Remove the opening tag
			preg_match( '/^<gallery([^>]*)>/', $gallery, $matches );
			$openingTag = $matches[0];
			$gallery = str_replace( $openingTag, '', $gallery );

			// @todo Fix attributes
			$attributes = $matches[1];

			// Remove the closing tag
			$gallery = preg_replace( '/<\/gallery>/', '', $gallery );

			// Mask subelements that may cause trouble
			$elements = array_merge(
				self::getElements( '{{', '}}', $gallery ),
				self::getElements( '[[', ']]', $gallery )
			);
			$gallery = self::maskElements( $elements, $gallery );

			// Fix each item
			$items = explode( "\n", $gallery );
			foreach ( $items as $item ) {

				// Save the original wikitext to replace it later
				$originalItem = $item;

				$params = explode( '|', $item );
				$params = array_map( 'trim', $params );

				// Fix filename
				$filename = array_shift( $params );
				$filename = preg_replace( '/^File: */i', '', $filename );
				$filename = preg_replace( '/^Image: */i', '', $filename );
				$filename = rawurldecode( $filename );
				$filename = str_replace( '_', ' ', $filename );
				$filename = trim( $filename );
				$filename = ucfirst( $filename );
				$filename = 'File:' . $filename;

				// Rebuild the item
				$item = $filename;
				foreach ( $params as $param ) {
					$parts = explode( '=', $param, 2 );
					$parts = array_map( 'trim', $parts );
					if ( count( $parts ) === 2 ) {
						$key = $parts[0];
						$value = $parts[1];
						if ( $value === '' ) {
							continue;
						}
						if ( $key === 'link' ) {
							$value = self::unmaskElements( $elements, $value );
							// link=[[foo|bar]] → link=foo
							if ( preg_match( '/^\[\[.+\]\]$/', $value ) ) {
								$value = trim( $value, '[]' );
								$value = explode( '|', $value )[0];
							// link=[https://example.com example] → link=https://example.com
							} elseif ( preg_match( '/^\[.+\]$/', $value ) ) {
								$value = trim( $value, '[]' );
								$value = explode( ' ', $value )[0];
							}
							// link=http://fo%C3%B3 → link=http://foó
							$value = rawurldecode( $value );
							// link=foo_bar → link=Foo bar
							if ( !preg_match( '/^https?:/', $value ) ) {
								$value = str_replace( '_', ' ', $value );
								$value = ucfirst( $value );
							}
						}
						$item .= "|$key=$value";
					} else {
						$value = $parts[0];
						if ( in_array( $value, [ 'thumb', 'center', 'left', 'right' ] ) ) {
							continue;
						}
						if ( preg_match( '/\d+px/', $value ) || preg_match( '/\d+x\d+px/', $value ) ) {
							continue;
						}
						$item .= "|$value";
					}
				}

				$gallery = str_replace( $originalItem, $item, $gallery );
			}

			// Unmask subelements
			$gallery = self::unmaskElements( $elements, $gallery );

			// <gallery>Foo.jpg</gallery> → <gallery>\nFoo.jpg\n</gallery>
			$gallery = "\n" . trim( $gallery ) . "\n";

			// Restore the tags
			$gallery = $openingTag . $gallery . "</gallery>";

			// Replace the original wikitext for the fixed one
			$wikitext = str_replace( $original, $gallery, $wikitext );
		}
		return $wikitext;
	}

	public static function fixReferences( string $wikitext ): string {
		// Fix spacing
		$wikitext = preg_replace( "/<ref +name += +/", "<ref name=", $wikitext );
		$wikitext = preg_replace( "/<ref([^>]+[^ ]+)\/>/", "<ref$1 />", $wikitext );

		// Fix quotes
		$wikitext = preg_replace( "/<ref name=' *([^']+) *'/", '<ref name="$1"', $wikitext );
		$wikitext = preg_replace( '/<ref name=([^" \/>]+)/', '<ref name="$1"', $wikitext );

		// Remove spaces or newlines after opening ref tags
		$wikitext = preg_replace( "/<ref([^>\/]*)>[ \n]+/", "<ref$1>", $wikitext );

		// Fix empty references with name
		$wikitext = preg_replace( '/<ref name="([^"]+)"><\/ref>/', '<ref name="$1" />', $wikitext );

		// Remove empty references
		$wikitext = preg_replace( "/<ref><\/ref>/", '', $wikitext );

		// Remove spaces or newlines around opening ref tags
		$wikitext = preg_replace( "/[ \n]*<ref([^>\/]*)>[ \n]*/", "<ref$1>", $wikitext );

		// Remove spaces or newlines before closing ref tags
		$wikitext = preg_replace( "/[ \n]+<\/ref>/", "</ref>", $wikitext );

		// Move references after punctuation
		$wikitext = preg_replace( "/<ref([^<]+)<\/ref>([.,;:])/", "$2<ref$1</ref>", $wikitext );
		$wikitext = preg_replace( "/<ref([^>]+)\/>([.,;:])/", "$2<ref$1/>", $wikitext );

		return $wikitext;
	}

	public static function fixLists( string $wikitext ): string {
		// Remove extra spaces between list items
		$wikitext = preg_replace( "/^([*#]) ?([*#])? ?([*#])?/m", "$1$2$3", $wikitext );

		// Remove empty list items
		$wikitext = preg_replace( "/^([*#]+)$/m", '', $wikitext );

		// Add initial space to list items
		$wikitext = preg_replace( "/^([*#]+)([^ ]?)/m", "$1 $2", $wikitext );

		// Remove line breaks after list items
		$wikitext = preg_replace( "/^([*#]+[^\n]+)<br ?\/?>$/mi", "$1", $wikitext );

		// Remove newlines between lists
		$wikitext = preg_replace( "/^\n+([*#]+)/m", "$1", $wikitext );

		// Give lists some room
		$wikitext = preg_replace( "/^([^*#][^\n]+)\n([*#])/m", "$1\n\n$2", $wikitext );
		$wikitext = preg_replace( "/^([*#][^\n]+)\n([^*#])/m", "$1\n\n$2", $wikitext );

		return $wikitext;
	}

	public static function fixSections( string $wikitext ): string {
		// Fix spacing
		$wikitext = preg_replace( "/^(=+) *(.+?) *(=+) *$/m", "\n\n$1 $2 $3\n\n", $wikitext );
		$wikitext = preg_replace( "/\n\n\n+/m", "\n\n", $wikitext );
		$wikitext = trim( $wikitext );

		// Remove bold
		$wikitext = preg_replace( "/^(=+) '''(.+?)''' (=+)$/m", "$1 $2 $3", $wikitext );

		// Remove trailing colon
		$wikitext = preg_replace( "/^(=+) (.+?): (=+)$/m", "$1 $2 $3", $wikitext );

		return $wikitext;
	}

	/**
	 * Move categories to the bottom
	 * and remove duplicate categories
	 * @todo i18n
	 */
	public static function fixCategories( string $wikitext ): string {
		// Mask category links in SemanticMediaWiki #ask queries and include tags
		$elements = array_merge(
			self::getElements( '{{#ask', '}}', $wikitext ),
			self::getElements( "<noinclude>", "</noinclude>", $wikitext ),
			self::getElements( "<includeonly>", "</includeonly>", $wikitext ),
			self::getElements( "<onlyinclude>", "</onlyinclude>", $wikitext )
		);
		$wikitext = self::maskElements( $elements, $wikitext );

		$count = preg_match_all( "/\[\[Category:[^]]+\]\]/", $wikitext, $matches );
		if ( $count ) {
			$categories = $matches[0];
			$categories = array_unique( $categories );
			$wikitext .= "\n";
			foreach ( $categories as $category ) {
				$wikitext = str_replace( $category, '', $wikitext );
				$wikitext .= "\n" . $category;
			}
		}

		// Restore #ask queries
		$wikitext = self::unmaskElements( $elements, $wikitext );

		return $wikitext;
	}

	public static function fixSpacing( string $wikitext ): string {
		// Add newlines to simplify regexes
		$wikitext = "\n$wikitext\n";

		// Give block-level templates some room
		$templates = self::getElements( "{{", "}}", $wikitext );
		foreach ( $templates as $template ) {
			if ( strpos( $template, "\n|" ) ) {
				$wikitext = str_replace( $template, "\n\n$template\n\n", $wikitext );
			}
		}

		// Give other block-level elements some room
		$blocks = array_merge(
			self::getElements( "{|", "\n|}", $wikitext ),
			self::getElements( "\n[[File:", "]]", $wikitext ),
			self::getElements( "<gallery", "</gallery>", $wikitext )
		);
		foreach ( $blocks as $block ) {
			$wikitext = str_replace( $block, "\n\n$block\n\n", $wikitext );
		}

		// Fix tabs in code blocks
		$wikitext = preg_replace( "/^  {8}/m", " \t\t\t\t", $wikitext );
		$wikitext = preg_replace( "/^  {6}/m", " \t\t\t", $wikitext );
		$wikitext = preg_replace( "/^  {4}/m", " \t\t", $wikitext );
		$wikitext = preg_replace( "/^  {2}/m", " \t", $wikitext );

		// Remove excessive spaces
		$wikitext = preg_replace( "/  +/", " ", $wikitext );

		// Remove trailing spaces, except in code blocks
		$wikitext = preg_replace( "/^ $/m", "@@@", $wikitext );
		$wikitext = preg_replace( "/ +$/m", '', $wikitext );
		$wikitext = preg_replace( "/^@@@$/m", " ", $wikitext );

		// Fix line breaks
		$wikitext = preg_replace( "/ *<br ?\/?> */i", "<br>", $wikitext );

		// Remove excessive newlines
		$wikitext = preg_replace( "/^\n\n+/m", "\n", $wikitext );

		// Remove leading newlines
		$wikitext = preg_replace( "/^\n+/", '', $wikitext );

		// Remove trailing newlines
		$wikitext = preg_replace( "/\n+$/", '', $wikitext );

		return $wikitext;
	}

	/**
	 * Helper method to get elements that may have similar elements nested inside
	 */
	public static function getElements( string $prefix, string $suffix, string $wikitext ): array {
		$elements = [];
		$start = strpos( $wikitext, $prefix );
		while ( $start !== false ) {
			$depth = 0;
			for ( $position = $start; $position < strlen( $wikitext ); $position++ ) {
				if ( substr( $wikitext, $position, strlen( $prefix ) ) === $prefix ) {
					$position += strlen( $prefix ) - 1;
					$depth++;
				}
				if ( substr( $wikitext, $position, strlen( $suffix ) ) === $suffix ) {
					$position += strlen( $suffix ) - 1;
					$depth--;
				}
				if ( !$depth ) {
					break;
				}
			}
			$end = $position - $start + 1;
			$element = substr( $wikitext, $start, $end );
			$elements[] = $element;
			$start = strpos( $wikitext, $prefix, $start + 1 );
		}
		return $elements;
	}

	/**
	 * Helper method to replace all the given elements in the given wikitext with unique tokens
	 */
	public static function maskElements( array &$elements, string $wikitext, string $prefix = '' ): string {
		// Sort elements by length to replace outer elements before nested elements
		usort( $elements, static fn ( $a, $b ) => strlen( $b ) - strlen( $a ) );
		foreach ( $elements as $i => $element ) {
			$position = strpos( $wikitext, $element );
			if ( $position !== false ) {
				$token = '@@@' . $prefix . $i . '@@@';
				$wikitext = substr_replace( $wikitext, $token, $position, strlen( $element ) );
			}
		}
		return $wikitext;
	}

	/**
	 * Helper method to restore all the given elements in the given wikitext
	 */
	public static function unmaskElements( array &$elements, string $wikitext, string $prefix = '' ): string {
		$elements = array_reverse( $elements, true );
		foreach ( $elements as $i => $element ) {
			$token = '@@@' . $prefix . $i . '@@@';
			$wikitext = str_replace( $token, $element, $wikitext );
		}
		return $wikitext;
	}
}
