<?php
/*
 * Permission is hereby granted, free of charge, to any person obtaining a
 * copy of this software and associated documentation files (the "Software"),
 * to deal in the Software without restriction, including without limitation
 * the rights to use, copy, modify, merge, publish, distribute, sublicense,
 * and/or sell copies of the Software, and to permit persons to whom the
 * Software is furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING
 * FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER
 * DEALINGS IN THE SOFTWARE.
 */

namespace MediaWiki\Extension\DisplayTitle;

use HtmlArmor;
use MediaWiki\Config\ServiceOptions;
use MediaWiki\Language\Language;
use MediaWiki\Output\OutputPage;
use MediaWiki\Page\PageProps;
use MediaWiki\Page\RedirectLookup;
use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Title\NamespaceInfo;
use MediaWiki\Title\Title;
use Wikimedia\Parsoid\Core\TOCData;
use Wikimedia\Parsoid\DOM\Comment;
use Wikimedia\Parsoid\DOM\Element;
use Wikimedia\Parsoid\Utils\ContentUtils;
use Wikimedia\Parsoid\Utils\DOMCompat;
use Wikimedia\Parsoid\Utils\DOMUtils;

class DisplayTitleService {
	public const CONSTRUCTOR_OPTIONS = [
		'DisplayTitleHideSubtitle',
		'DisplayTitleExcludes',
		'DisplayTitleExcludeLinksToNamespaces',
		'DisplayTitleFollowRedirects'
	];

	private readonly bool $hideSubtitle;
	private readonly array $excludes;
	private readonly array $excludeLinksToNamespaces;
	private readonly bool $followRedirects;
	private int $prefixIndexDepth = 0;

	public function __construct(
		ServiceOptions $options,
		private readonly NamespaceInfo $namespaceInfo,
		private readonly RedirectLookup $redirectLookup,
		private readonly PageProps $pageProps,
		private readonly WikiPageFactory $wikiPageFactory,
		private readonly Language $contentLanguage,
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
		$this->hideSubtitle = $options->get( 'DisplayTitleHideSubtitle' );
		$this->excludes = $options->get( 'DisplayTitleExcludes' );
		$this->excludeLinksToNamespaces = $options->get( 'DisplayTitleExcludeLinksToNamespaces' );
		$this->followRedirects = $options->get( 'DisplayTitleFollowRedirects' );
	}

	/**
	 * Determines link text for self-links and standard links.
	 * If a link is customized by a user (e. g. [[Target|Text]])
	 * it should remain intact. Let us assume a link is not customized if its
	 * html is the prefixed or (to support Semantic MediaWiki queries)
	 * non-prefixed title of the target page, or the end of it shown by
	 * Special:PrefixIndex with stripprefix.
	 *
	 * @since 1.3
	 * @param string $pageTitle
	 * @param Title $target the Title object that the link is pointing to
	 * @param string|HtmlArmor &$html the HTML of the link text
	 * @param bool $wrap whether to wrap result in HtmlArmor
	 */
	public function handleLink( string $pageTitle, Title $target, &$html, bool $wrap ) {
		// Do not use DisplayTitle if current page is defined in $wgDisplayTitleExcludes
		if ( in_array( $pageTitle, $this->excludes ) ) {
			return;
		}

		// Do not use DisplayTitle if the target title namespace is defined in $wgDisplayTitleExcludeLinksToNamespaces
		if ( in_array( $target->getNamespace(), $this->excludeLinksToNamespaces ) ) {
			return;
		}

		// Do not use DisplayTitle if the current page is a redirect to the page being linked
		$title = Title::newFromText( $pageTitle );
		if ( $title->canExist() ) {
			$wikipage = $this->wikiPageFactory->newFromTitle( $title );
			$redirectTarget = $this->redirectLookup->getRedirectTarget( $wikipage );
			if ( $redirectTarget && $pageTitle === $target->getPrefixedText() ) {
				return;
			}
		}

		$customized = false;
		$text = null;
		if ( $html !== null ) {
			if ( is_string( $html ) ) {
				$text = str_replace( '_', ' ', $html );
			} elseif ( is_int( $html ) ) {
				$text = (string)$html;
			} elseif ( $html instanceof HtmlArmor ) {
				$text = HtmlArmor::getHtml( $html );
				// Remove html tags used for highlighting matched words in the title, see T355481
				$text = strip_tags( $text );
				$text = str_replace( '_', ' ', $text );
			}

			// handle named Semantic MediaWiki subobjects (see T275984) by removing trailing fragment
			// skip fragment detection on category pages
			$fragment = '#' . $target->getFragment();
			if ( $text !== null && $fragment !== '#' && $target->getNamespace() !== NS_CATEGORY ) {
				$fragmentLength = strlen( $fragment );
				if ( substr( $text, -$fragmentLength ) === $fragment ) {
					// Remove fragment text from the link text
					$textTitle = substr( $text, 0, -$fragmentLength );
					$textFragment = substr( $fragment, 1 );
				} else {
					$textTitle = $text;
					$textFragment = '';
				}
				if ( $textTitle === '' || $textFragment === '' ) {
					$customized = true;
				} else {
					$text = $textTitle;
					if ( $wrap ) {
						$html = new HtmlArmor( $text );
					}
					$customized = $text !== $target->getPrefixedText() && $text !== $target->getText()
						&& !$this->isPageNameWithOtherNamespaceName( $text, $target );
				}
			} else {
				$customized = $text !== null
					&& $text !== $target->getPrefixedText()
					&& !$this->isPageNameWithoutNamespace( $text, $target )
					&& !$this->isPageNameWithOtherNamespaceName( $text, $target );
			}
		}
		if ( !$customized && $this->getDisplayTitle( $target, $displayTitle ) ) {
			if ( $text !== null && $target->getNamespace() !== NS_MAIN
				&& $this->isPageNameWithoutNamespace( $text, $target )
			) {
				// The link text leaves out the namespace, as in the category links at the
				// bottom of a page, so leave it out of the display title too.
				$displayTitle = $this->removeNamespace( $displayTitle, $target );
			}
			$html = $wrap ? new HtmlArmor( $displayTitle ) : $displayTitle;
		}
	}

	/**
	 * Note the start of Special:PrefixIndex, which may be transcluded in a page.
	 *
	 * @since 4.5.1
	 */
	public function startPrefixIndex(): void {
		$this->prefixIndexDepth++;
	}

	/**
	 * Note the end of Special:PrefixIndex.
	 *
	 * @since 4.5.1
	 */
	public function endPrefixIndex(): void {
		$this->prefixIndexDepth = max( 0, $this->prefixIndexDepth - 1 );
	}

	/**
	 * Whether the link text is the target's page name without its namespace, or
	 * its subpage name. In Special:PrefixIndex with stripprefix, the link text is
	 * whatever is left of the page name after the prefix, which need not start at
	 * a slash, and the namespace need not have subpages.
	 *
	 * @param string $text
	 * @param Title $target
	 * @return bool
	 */
	private function isPageNameWithoutNamespace( string $text, Title $target ): bool {
		if ( $text === $target->getText() || $text === $target->getSubpageText() ) {
			return true;
		}
		return $this->prefixIndexDepth > 0 && $text !== '' && str_ends_with( $target->getText(), $text );
	}

	/**
	 * Remove the namespace from the start of a display title, if it is there.
	 *
	 * @param string $displayTitle
	 * @param Title $target
	 * @return string
	 */
	private function removeNamespace( string $displayTitle, Title $target ): string {
		$parts = explode( ':', $displayTitle, 2 );
		if ( count( $parts ) < 2 || trim( $parts[1] ) === '' || str_contains( $parts[0], '<' ) ||
			$this->contentLanguage->getNsIndex( strtr( trim( $parts[0] ), ' ', '_' ) ) !== $target->getNamespace()
		) {
			return $displayTitle;
		}
		return $parts[1];
	}

	/**
	 * Whether the link text is the target's page name with its namespace written
	 * another way than getPrefixedText() does: the canonical name, an alias, or the
	 * other gender form of a user namespace.
	 *
	 * @param string $text
	 * @param Title $target
	 * @return bool
	 */
	private function isPageNameWithOtherNamespaceName( string $text, Title $target ): bool {
		$parts = explode( ':', $text, 2 );
		if ( count( $parts ) < 2 || $target->getNamespace() === NS_MAIN || $parts[1] !== $target->getText() ) {
			return false;
		}
		return $this->contentLanguage->getNsIndex( strtr( $parts[0], ' ', '_' ) ) === $target->getNamespace();
	}

	/**
	 * Apply handleLink() to the wikilinks in Parsoid HTML. Parsoid builds its
	 * links without the HtmlPageLinkRendererBegin and SelfLinkBegin hooks.
	 *
	 * @since 4.2
	 * @param string $html Parsoid HTML, before relative links are expanded
	 * @param string|null $pageTitle Prefixed text of the page being viewed
	 * @param TOCData|null $tocData Table of contents to update for headings with changed links
	 * @return string The HTML, unchanged if no link text changed
	 */
	public function handleParsoidLinks( string $html, ?string $pageTitle, ?TOCData $tocData = null ): string {
		$fragment = DOMUtils::parseHTMLToFragment( DOMCompat::newDocument( true ), $html );
		$changed = false;
		$headings = [];
		foreach ( DOMCompat::querySelectorAll( $fragment, 'a[rel~="mw:WikiLink"]' ) as $link ) {
			$target = $this->getParsoidLinkTarget( $link->getAttribute( 'href' ) );
			if ( $target === null ) {
				continue;
			}
			$classes = DOMCompat::getClassList( $link );
			$isSelfLink = $classes->contains( 'mw-selflink' ) || $classes->contains( 'mw-selflink-fragment' );
			$linkPage = $isSelfLink ? $target->getPrefixedText() : $pageTitle;
			if ( $linkPage === null ) {
				continue;
			}
			$original = DOMCompat::getInnerHTML( $link );
			// Parsoid escapes '&' in link text, which the legacy parser passes
			// to the link hooks as is; handleLink() compares it with page names.
			$input = strtr( $original, [ '&amp;' => '&' ] );
			// Self links are handled as in onSelfLinkBegin(), others as in
			// onHtmlPageLinkRendererBegin().
			$text = $isSelfLink ? $input : new HtmlArmor( $input );
			$this->handleLink( $linkPage, $target, $text, !$isSelfLink );
			$text = (string)( $text instanceof HtmlArmor ? HtmlArmor::getHtml( $text ) : $text );
			if ( $text === $input ) {
				continue;
			}
			if ( str_starts_with( $input, $text . '#' ) ) {
				// handleLink() removed the fragment from the link text
				$text = strtr( $text, [ '&' => '&amp;' ] );
			}
			if ( $text !== $original ) {
				DOMCompat::setInnerHTML( $link, $text );
				$changed = true;
				$heading = $link->parentNode;
				while ( $heading !== null && !DOMUtils::isHeading( $heading ) ) {
					$heading = $heading->parentNode;
				}
				if ( $heading instanceof Element ) {
					$headings[spl_object_id( $heading )] = $heading;
				}
			}
		}
		if ( $tocData !== null ) {
			foreach ( $headings as $heading ) {
				$this->updateTocLine( $heading, $heading->getAttribute( 'id' ), $tocData );
			}
		}
		return $changed ? ContentUtils::toXML( $fragment, [ 'innerXML' => true ] ) : $html;
	}

	/**
	 * Update the table of contents lines of headings with links in legacy parser
	 * output, which the parser builds from the link text in the wikitext rather than
	 * from the link text after the link hooks have run.
	 *
	 * @param string $html Legacy parser HTML, after the links are rendered
	 * @param TOCData $tocData
	 */
	public function updateTocLines( string $html, TOCData $tocData ): void {
		$fragment = DOMUtils::parseHTMLToFragment( DOMCompat::newDocument( true ), $html );
		foreach ( DOMCompat::querySelectorAll( $fragment, '[data-mw-anchor]' ) as $heading ) {
			if ( DOMCompat::querySelector( $heading, 'a' ) !== null ) {
				$this->updateTocLine( $heading, $heading->getAttribute( 'data-mw-anchor' ), $tocData );
			}
		}
	}

	/**
	 * Set the table of contents line of the section with the given anchor to
	 * the content of its heading, cleaned up as the parsers do.
	 *
	 * @param Element $heading
	 * @param string $anchor
	 * @param TOCData $tocData
	 */
	private function updateTocLine( Element $heading, string $anchor, TOCData $tocData ): void {
		foreach ( $tocData->getSections() as $section ) {
			if ( $section->anchor !== $anchor ) {
				continue;
			}
			$clone = $heading->cloneNode( true );
			'@phan-var Element $clone';
			if ( $this->cleanUpTocLine( $clone ) ) {
				$line = trim( DOMCompat::getInnerHTML( $clone ) );
				if ( $line !== '' ) {
					$section->line = $line;
				}
			}
			return;
		}
	}

	/**
	 * Remove the markup that the parsers leave out of table of contents lines.
	 * Follows Parser::cleanUpTocLine() in core and Headings::processHeadingContent()
	 * in Parsoid.
	 *
	 * @param Element $container
	 * @return bool false if the content has markup this does not handle, so the
	 *  line should be left as the parser made it
	 */
	private function cleanUpTocLine( Element $container ): bool {
		$allowedTags = [ 'span', 'sup', 'sub', 'bdi', 'i', 'b', 's', 'strike', 'q' ];
		$node = $container->firstChild;
		while ( $node !== null ) {
			$next = $node->nextSibling;
			if ( $node instanceof Element ) {
				$nodeName = strtolower( $node->nodeName );
				if ( DOMUtils::hasTypeOf( $node, 'mw:LanguageVariant' ) ) {
					return false;
				}
				if ( in_array( $nodeName, [ 'style', 'script', 'mw:editsection' ], true ) ) {
					$container->removeChild( $node );
				} elseif ( in_array( $nodeName, $allowedTags, true )
					&& !( $nodeName === 'span' && DOMUtils::hasTypeOf( $node, 'mw:Entity' ) )
				) {
					$removeAttrs = [];
					foreach ( $node->attributes as $attr ) {
						if ( !( $nodeName === 'span' && $attr->name === 'dir'
							&& ( $attr->value === 'rtl' || $attr->value === 'ltr' ) )
						) {
							$removeAttrs[] = $attr->name;
						}
					}
					foreach ( $removeAttrs as $name ) {
						$node->removeAttribute( $name );
					}
					if ( !$this->cleanUpTocLine( $node ) ) {
						return false;
					}
					if ( $nodeName === 'span' && !$node->hasChildNodes() ) {
						$container->removeChild( $node );
					}
				} else {
					if ( $node->firstChild !== null ) {
						$next = $node->firstChild;
						while ( $node->firstChild !== null ) {
							$container->insertBefore( $node->firstChild, $node );
						}
					}
					$container->removeChild( $node );
				}
			} elseif ( $node instanceof Comment ) {
				$container->removeChild( $node );
			}
			$node = $next;
		}
		return true;
	}

	/**
	 * @param string|null $href A Parsoid wikilink href, such as ./Page_name#Fragment
	 * @return Title|null
	 */
	private function getParsoidLinkTarget( ?string $href ): ?Title {
		if ( $href === null || !str_starts_with( $href, './' ) ) {
			return null;
		}
		[ $path, $fragment ] = array_pad( explode( '#', substr( $href, 2 ), 2 ), 2, '' );
		$path = explode( '?', $path, 2 )[0];
		$title = Title::newFromText( rawurldecode( $path ) );
		if ( $title !== null && $fragment !== '' ) {
			$title = $title->createFragmentTarget( str_replace( '_', ' ', rawurldecode( $fragment ) ) );
		}
		return $title;
	}

	/**
	 * Get displaytitle page property text.
	 *
	 * @since 1.0
	 * @param Title $title the Title object for the page
	 * @param string|HtmlArmor|null &$displaytitle to return the display title, if set
	 * @param bool $wrap whether to wrap result in HtmlArmor
	 * @return bool true if the page has a displaytitle page property that is
	 * different from the prefixed page name, false otherwise
	 */
	public function getDisplayTitle( Title $title, &$displaytitle, bool $wrap = false ): bool {
		$title = $title->createFragmentTarget( '' );

		if ( !$title->canExist() ) {
			// If the Title isn't a valid content page (e.g. Special:UserLogin), just return.
			return false;
		}

		$originalPageName = $title->getPrefixedText();
		$wikipage = $this->wikiPageFactory->newFromTitle( $title );
		$redirect = false;
		if ( $this->followRedirects ) {
			$redirectTarget = $this->redirectLookup->getRedirectTarget( $wikipage );
			if ( $redirectTarget !== null ) {
				$redirect = true;
				$title = Title::newFromLinkTarget( $redirectTarget );
			}
		}
		$id = $title->getArticleID();
		$values = $this->pageProps->getProperties( $title, 'displaytitle' );
		if ( array_key_exists( $id, $values ) ) {
			$value = $values[$id];
			if ( trim( str_replace( '&#160;', '', strip_tags( $value ) ) ) !== '' &&
				$value !== $originalPageName ) {
				$displaytitle = $value;
				if ( $wrap ) {
					// @phan-suppress-next-line SecurityCheck-XSS
					$displaytitle = new HtmlArmor( $displaytitle );
				}
				return true;
			}
		} elseif ( $redirect ) {
			$displaytitle = $title->getPrefixedText();
			if ( $wrap ) {
				$displaytitle = new HtmlArmor( $displaytitle );
			}
			return true;
		}
		return false;
	}

	/**
	 * Display subtitle if requested
	 *
	 * @since 4.0
	 * @param OutputPage $out
	 * @return void
	 */
	public function setSubtitle( OutputPage $out ): void {
		if ( $this->hideSubtitle ) {
			return;
		}
		$title = $out->getTitle();
		if ( !$title->isTalkPage() ) {
			$found = $this->getDisplayTitle( $title, $displaytitle );
		} else {
			$subjectPage = Title::castFromLinkTarget( $this->namespaceInfo->getSubjectPage( $title ) );
			if ( $subjectPage->exists() ) {
				$found = $this->getDisplayTitle( $subjectPage, $displaytitle );
			} else {
				$found = false;
			}
		}
		if ( $found ) {
			$out->addSubtitle( "<span class=\"mw-displaytitle-subtitle\">" . $title->getPrefixedText() . "</span>" );
		}
	}
}
