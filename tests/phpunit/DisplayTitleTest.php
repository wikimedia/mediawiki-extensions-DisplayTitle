<?php

namespace MediaWiki\Extension\DisplayTitle\Tests;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use ParserOptions;
use RequestContext;
use WikitextContent;

/**
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleHooks::onHtmlPageLinkRendererBegin
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleHooks::onSelfLinkBegin
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleHooks::onParserOutputPostCacheTransform
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::handleParsoidLinks
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleHooks::onParserAfterTidy
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::updateTocLines
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::updateTocLine
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::cleanUpTocLine
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::handleLink
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::isPageNameWithOtherNamespaceName
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::removeNamespace
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::isPageNameWithoutNamespace
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::startPrefixIndex
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleService::endPrefixIndex
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleHooks::onSpecialPageBeforeExecute
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleHooks::onSpecialPageAfterExecute
 * @group Database
 *
 * Elephant Page = regular content page (no display title)
 * Redirect To Elephant Page = redirect to Elephant Page
 * User:Elephant Page = user page (no display title)
 * Snake Page = self link page (no display title)
 * Dingo Page = regular content page (display title)
 * Redirect To Dingo Page = redirect to Dingo Page
 * User:Dingo Page = user page (display title)
 * Sable Page = self link page (display title)
 */
class DisplayTitleTest extends MediaWikiIntegrationTestCase {

	public function setUp(): void {
		parent::setUp();
		$this->overrideConfigValues( [
			'AllowDisplayTitle' => true,
			'RestrictDisplayTitle' => false
		] );
		RequestContext::getMain()->setTitle( Title::newFromText( 'Main Page' ) );
	}

	/**
	 * @dataProvider provideTestLinksWithParsers
	 */
	public function testLinks( $testName, $titleText, $wikitext, $extraPages, $expectedLinkText, $useParsoid ) {
		Title::clearCaches();
		$wikiPageFactory = $this->getServiceContainer()->getWikiPageFactory();

		$user = $this->getTestSysop()->getUser();
		foreach ( $extraPages as $extraTitle => $extraWikitext ) {
			$page = $wikiPageFactory->newFromTitle( Title::newFromText( $extraTitle ) );
			$updater = $page->newPageUpdater( $user );
			$updater->setContent( 'main', new WikitextContent( $extraWikitext ) );
			$updater->saveRevision(
				CommentStoreComment::newUnsavedComment( 'new test page' ),
				EDIT_AUTOSUMMARY
			);
		}

		$title = Title::newFromText( $titleText );
		$content = new WikitextContent( $wikitext );
		$parserOptions = new ParserOptions( $user );
		$parserOptions->setRemoveComments( true );
		$parserOptions->setUseParsoid( $useParsoid );
		$contentRenderer = $this->getServiceContainer()->getContentRenderer();
		$parserOutput = $contentRenderer->getParserOutput( $content, $title->toPageIdentity(), null, $parserOptions );
		$actual = $parserOutput->runOutputPipeline( $parserOptions )->getContentHolderText();

		$this->assertStringContainsString( '>' . $expectedLinkText . '</a>', $actual, $testName );
	}

	public static function provideTestLinksWithParsers() {
		return self::withParsers( self::provideTestLinks() );
	}

	public static function provideTestLinks() {
		// link to content page without display title
		$extraPages = [
			'Elephant Page' => 'Content'
		];

		yield [
			'Link to page without display title, no link text',
			'Test Page',
			'[[Elephant Page]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Link to page without display title, lower case page title, no link text',
			'Test Page',
			'[[elephant Page]]',
			$extraPages,
			'elephant Page'
		];

		yield [
			'Link to page without display title, fragment, no link text',
			'Test Page',
			'[[Elephant Page#Fragment]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Link to page without display title, page name link text',
			'Test Page',
			'[[Elephant Page|Elephant Page]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Link to page without display title, page name with underscores link text',
			'Test Page',
			'[[Elephant Page|Elephant_Page]]',
			$extraPages,
			'Elephant_Page'
		];

		yield [
			'Link to page without display title, lowercase page name, page name link text',
			'Test Page',
			'[[elephant Page|Elephant Page]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Link to page without display title, lowercase page name, lowercase page name link text',
			'Test Page',
			'[[elephant Page|elephant Page]]',
			$extraPages,
			'elephant Page'
		];

		yield [
			'Link to page without display title, lowercase page name link text',
			'Test Page',
			'[[Elephant Page|elephant Page]]',
			$extraPages,
			'elephant Page'
		];

		yield [
			'Link to page without display title, other link text',
			'Test Page',
			'[[Elephant Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		yield [
			'Link to page without display title, lowercase page name, other link text',
			'Test Page',
			'[[elephant Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		// link to redirect to content page without display title
		$extraPages = [
			'Elephant Page' => 'Content',
			'Redirect To Elephant Page' => '#REDIRECT [[Elephant Page]]'
		];

		yield [
			'Redirect to page without display title, no link text',
			'Test Page',
			'[[Redirect To Elephant Page]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Redirect to page without display title, lower case page title, no link text',
			'Test Page',
			'[[redirect To Elephant Page]]',
			$extraPages,
			'redirect To Elephant Page'
		];

		yield [
			'Redirect to page without display title, fragment, no link text',
			'Test Page',
			'[[Redirect To Elephant Page#Fragment]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Redirect to page without display title, page name link text',
			'Test Page',
			'[[Redirect To Elephant Page|Redirect To Elephant Page]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Redirect to page without display title, page name with underscores link text',
			'Test Page',
			'[[Redirect To Elephant Page|Redirect_To_Elephant_Page]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Redirect to page without display title, lowercase page name, page name link text',
			'Test Page',
			'[[redirect To Elephant Page|Redirect To Elephant Page]]',
			$extraPages,
			'Elephant Page'
		];

		yield [
			'Redirect to page without display title, lowercase page name, lowercase page name link text',
			'Test Page',
			'[[redirect To Elephant Page|redirect To Elephant Page]]',
			$extraPages,
			'redirect To Elephant Page'
		];

		yield [
			'Redirect to page without display title, lowercase page name link text',
			'Test Page',
			'[[Redirect To Elephant Page|redirect To Elephant Page]]',
			$extraPages,
			'redirect To Elephant Page'
		];

		yield [
			'Redirect to page without display title, other link text',
			'Test Page',
			'[[Redirect To Elephant Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		yield [
			'Redirect to page without display title, lowercase page name, other link text',
			'Test Page',
			'[[redirect To Elephant Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		// link to user page without display title
		$extraPages = [
			'User:Elephant Page' => 'Content'
		];

		yield [
			'Link to user page without display title, no link text',
			'Test Page',
			'[[User:Elephant Page]]',
			$extraPages,
			'User:Elephant Page'
		];

		yield [
			'Link to user page without display title, lower case page title, no link text',
			'Test Page',
			'[[User:elephant Page]]',
			$extraPages,
			'User:elephant Page'
		];

		yield [
			'Link to user page without display title, fragment, no link text',
			'Test Page',
			'[[User:Elephant Page#Fragment]]',
			$extraPages,
			'User:Elephant Page'
		];

		yield [
			'Link to user page without display title, page name link text',
			'Test Page',
			'[[User:Elephant Page|User:Elephant Page]]',
			$extraPages,
			'User:Elephant Page'
		];

		yield [
			'Link to user page without display title, page name with underscores link text',
			'Test Page',
			'[[User:Elephant Page|User:Elephant_Page]]',
			$extraPages,
			'User:Elephant_Page'
		];

		yield [
			'Link to user page without display title, lowercase page name, page name link text',
			'Test Page',
			'[[User:elephant Page|User:Elephant Page]]',
			$extraPages,
			'User:Elephant Page'
		];

		yield [
			'Link to user page without display title, lowercase page name, lowercase page name link text',
			'Test Page',
			'[[User:elephant Page|User:elephant Page]]',
			$extraPages,
			'User:elephant Page'
		];

		yield [
			'Link to user page without display title, lowercase page name link text',
			'Test Page',
			'[[User:Elephant Page|User:elephant Page]]',
			$extraPages,
			'User:elephant Page'
		];

		yield [
			'Link to user page without display title, other link text',
			'Test Page',
			'[[User:Elephant Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		yield [
			'Link to user page without display title, lowercase page name, other link text',
			'Test Page',
			'[[User:elephant Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		// link to content page with display title
		$extraPages = [
			'Dingo Page' => '{{DISPLAYTITLE:Zebra}}'
		];

		yield [
			'Link to page with display title, no link text',
			'Test Page',
			'[[Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to page with display title, lower case page title, no link text',
			'Test Page',
			'[[dingo Page]]',
			$extraPages,
			'dingo Page'
		];

		yield [
			'Link to page with display title, fragment, no link text',
			'Test Page',
			'[[Dingo Page#Fragment]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to page with display title, page name link text',
			'Test Page',
			'[[Dingo Page|Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to page with display title, page name with underscores link text',
			'Test Page',
			'[[Dingo Page|Dingo_Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to page with display title, lowercase page name, page name link text',
			'Test Page',
			'[[dingo Page|Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to page with display title, lowercase page name, lowercase page name link text',
			'Test Page',
			'[[dingo Page|dingo Page]]',
			$extraPages,
			'dingo Page'
		];

		yield [
			'Link to page with display title, lowercase page name link text',
			'Test Page',
			'[[Dingo Page|dingo Page]]',
			$extraPages,
			'dingo Page'
		];

		yield [
			'Link to page with display title, other link text',
			'Test Page',
			'[[Dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		yield [
			'Link to page with display title, lowercase page name, other link text',
			'Test Page',
			'[[dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		// link to redirect to content page with display title
		$extraPages = [
			'Dingo Page' => '{{DISPLAYTITLE:Zebra}}',
			'Redirect To Dingo Page' => '#REDIRECT [[Dingo Page]]'
		];

		yield [
			'Redirect to page with display title, no link text',
			'Test Page',
			'[[Redirect To Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Redirect to page with display title, lower case page title, no link text',
			'Test Page',
			'[[redirect To Dingo Page]]',
			$extraPages,
			'redirect To Dingo Page'
		];

		yield [
			'Redirect to page with display title, fragment, no link text',
			'Test Page',
			'[[Redirect To Dingo Page#Fragment]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Redirect to page with display title, page name link text',
			'Test Page',
			'[[Redirect To Dingo Page|Redirect To Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Redirect to page with display title, page name with underscores link text',
			'Test Page',
			'[[Redirect To Dingo Page|Redirect_To_Dingo_Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Redirect to page with display title, lowercase page name, page name link text',
			'Test Page',
			'[[redirect To Dingo Page|Redirect To Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Redirect to page with display title, lowercase page name, lowercase page name link text',
			'Test Page',
			'[[redirect To Dingo Page|redirect To Dingo Page]]',
			$extraPages,
			'redirect To Dingo Page'
		];

		yield [
			'Redirect to page with display title, lowercase page name link text',
			'Test Page',
			'[[Redirect To Dingo Page|redirect To Dingo Page]]',
			$extraPages,
			'redirect To Dingo Page'
		];

		yield [
			'Redirect to page with display title, other link text',
			'Test Page',
			'[[Redirect To Dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		yield [
			'Redirect to page with display title, lowercase page name, other link text',
			'Test Page',
			'[[redirect To Dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		// link to user page with display title
		$extraPages = [
			'User:Dingo Page' => '{{DISPLAYTITLE:Zebra}}'
		];

		yield [
			'Link to user page with display title, no link text',
			'Test Page',
			'[[User:Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to user page with display title, lower case page title, no link text',
			'Test Page',
			'[[User:dingo Page]]',
			$extraPages,
			'User:dingo Page'
		];

		yield [
			'Link to user page with display title, fragment, no link text',
			'Test Page',
			'[[User:Dingo Page#Fragment]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to user page with display title, page name link text',
			'Test Page',
			'[[User:Dingo Page|User:Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to user page with display title, page name with underscores link text',
			'Test Page',
			'[[User:Dingo Page|User:Dingo_Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to user page with display title, lowercase page name, page name link text',
			'Test Page',
			'[[User:dingo Page|User:Dingo Page]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to user page with display title, lowercase page name, lowercase page name link text',
			'Test Page',
			'[[User:dingo Page|User:dingo Page]]',
			$extraPages,
			'User:dingo Page'
		];

		yield [
			'Link to user page with display title, lowercase page name link text',
			'Test Page',
			'[[User:Dingo Page|User:dingo Page]]',
			$extraPages,
			'User:dingo Page'
		];

		yield [
			'Link to user page with display title, other link text',
			'Test Page',
			'[[User:Dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		yield [
			'Link to user page with display title, lowercase page name, other link text',
			'Test Page',
			'[[User:dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		// link to pages with an ampersand in the page name
		$extraPages = [
			'Ant & Bee Page' => '{{DISPLAYTITLE:Wasp}}',
			'Moth & Fly Page' => 'Content'
		];

		yield [
			'Link to page with ampersand and display title, no link text',
			'Test Page',
			'[[Ant & Bee Page]]',
			$extraPages,
			'Wasp'
		];

		yield [
			'Link to page with ampersand and display title, fragment, no link text',
			'Test Page',
			'[[Ant & Bee Page#Fragment]]',
			$extraPages,
			'Wasp'
		];

		yield [
			'Link to page with ampersand without display title, fragment, no link text',
			'Test Page',
			'[[Moth & Fly Page#Fragment]]',
			$extraPages,
			'Moth &amp; Fly Page'
		];

		// link to page with display title that starts with the namespace
		$extraPages = [
			'Help:Dingo Page' => "{{DISPLAYTITLE:Help:''Zebra''}}",
			'Help:Dingo Page/Subpage' => "{{DISPLAYTITLE:help:''Coyote''}}",
			'Help:Elephant Page' => '{{DISPLAYTITLE:Project:Zebra}}'
		];

		yield [
			'Link to page with display title that starts with the namespace, no link text',
			'Test Page',
			'[[Help:Dingo Page]]',
			$extraPages,
			'Help:<i>Zebra</i>'
		];

		yield [
			'Link to page with display title that starts with the namespace, page name as link text',
			'Test Page',
			'[[Help:Dingo Page|Dingo Page]]',
			$extraPages,
			'<i>Zebra</i>'
		];

		yield [
			'Link to subpage with display title that starts with the namespace, subpage name as link text',
			'Test Page',
			'[[Help:Dingo Page/Subpage|Subpage]]',
			$extraPages,
			'<i>Coyote</i>'
		];

		yield [
			'Link to page with display title that starts with another namespace, page name as link text',
			'Test Page',
			'[[Help:Elephant Page|Elephant Page]]',
			$extraPages,
			'Project:Zebra'
		];

		// link to subpage in a namespace without subpages
		$extraPages = [
			'Kiwi Page/Subpage' => '{{DISPLAYTITLE:Zebra}}',
			'Kiwi Page/Subpage/Leaf' => '{{DISPLAYTITLE:Coyote}}'
		];

		yield [
			'Link to subpage in a namespace without subpages, last part of page name as link text',
			'Test Page',
			'[[Kiwi Page/Subpage|Subpage]]',
			$extraPages,
			'Subpage'
		];

		yield [
			'Link to subpage in a namespace without subpages, last two parts of page name as link text',
			'Test Page',
			'[[Kiwi Page/Subpage/Leaf|Subpage/Leaf]]',
			$extraPages,
			'Subpage/Leaf'
		];

		yield [
			'Link to subpage in a namespace without subpages, end of a part of page name as link text',
			'Test Page',
			'[[Kiwi Page/Subpage|page]]',
			$extraPages,
			'page'
		];

		yield [
			'Link to subpage in a namespace with subpages, last two parts of page name as link text',
			'Test Page',
			'[[Help:Kiwi Page/Subpage/Leaf|Subpage/Leaf]]',
			[ 'Help:Kiwi Page/Subpage/Leaf' => '{{DISPLAYTITLE:Coyote}}' ],
			'Subpage/Leaf'
		];

		yield [
			'Special:PrefixIndex with stripprefix',
			'Test Page',
			'{{Special:PrefixIndex/Kiwi Page/|stripprefix=1}}',
			$extraPages,
			'Zebra'
		];

		yield [
			'Special:PrefixIndex with stripprefix, subpage of subpage',
			'Test Page',
			'{{Special:PrefixIndex/Kiwi Page/|stripprefix=1}}',
			$extraPages,
			'Coyote'
		];

		yield [
			'Special:PrefixIndex with stripprefix, prefix without a trailing slash',
			'Test Page',
			'{{Special:PrefixIndex/Kiwi Page|stripprefix=1}}',
			$extraPages,
			'Zebra'
		];

		yield [
			'Special:PrefixIndex with stripprefix, prefix without a trailing slash, subpage of subpage',
			'Test Page',
			'{{Special:PrefixIndex/Kiwi Page|stripprefix=1}}',
			$extraPages,
			'Coyote'
		];

		yield [
			'Link after Special:PrefixIndex, last part of page name as link text',
			'Test Page',
			"{{Special:PrefixIndex/Kiwi Page/|stripprefix=1}}\n[[Kiwi Page/Subpage/Leaf|Leaf]]",
			$extraPages,
			'Leaf'
		];
	}

	/**
	 * @dataProvider provideTestNamespaceNamesWithParsers
	 */
	public function testNamespaceNames( $testName, $config, $gender, $wikitext, $expectedLinkText, $useParsoid ) {
		$this->overrideConfigValues( $config );
		Title::clearCaches();
		$services = $this->getServiceContainer();

		if ( $gender !== null ) {
			$owner = $services->getUserFactory()->newFromName( 'Dingo Page' );
			$owner->addToDatabase();
			$services->getUserOptionsManager()->setOption( $owner, 'gender', $gender );
			$services->getUserOptionsManager()->saveOptions( $owner );
		}

		$user = $this->getTestSysop()->getUser();
		$page = $services->getWikiPageFactory()->newFromTitle( Title::newFromText( 'User:Dingo Page' ) );
		$updater = $page->newPageUpdater( $user );
		$updater->setContent( 'main', new WikitextContent( '{{DISPLAYTITLE:Zebra}}' ) );
		$updater->saveRevision(
			CommentStoreComment::newUnsavedComment( 'new test page' ),
			EDIT_AUTOSUMMARY
		);

		$title = Title::newFromText( 'Test Page' );
		$content = new WikitextContent( $wikitext );
		$parserOptions = new ParserOptions( $user );
		$parserOptions->setRemoveComments( true );
		$parserOptions->setUseParsoid( $useParsoid );
		$parserOutput = $services->getContentRenderer()
			->getParserOutput( $content, $title->toPageIdentity(), null, $parserOptions );
		$actual = $parserOutput->runOutputPipeline( $parserOptions )->getContentHolderText();

		$this->assertStringContainsString( '>' . $expectedLinkText . '</a>', $actual, $testName );
	}

	public static function provideTestNamespaceNamesWithParsers() {
		return self::withParsers( self::provideTestNamespaceNames() );
	}

	public static function provideTestNamespaceNames() {
		// German has a male and a female form of the user namespace
		$german = [ 'LanguageCode' => 'de' ];

		yield [
			'Gendered namespace, default form',
			$german, null,
			'[[Benutzer:Dingo Page]]',
			'Zebra'
		];

		yield [
			'Gendered namespace, female form, owner has no gender set',
			$german, null,
			'[[Benutzerin:Dingo Page]]',
			'Zebra'
		];

		yield [
			'Gendered namespace, canonical name',
			$german, null,
			'[[User:Dingo Page]]',
			'Zebra'
		];

		yield [
			'Gendered namespace, lowercase namespace name',
			$german, null,
			'[[benutzerin:Dingo Page]]',
			'Zebra'
		];

		yield [
			'Gendered namespace, fragment',
			$german, null,
			'[[Benutzerin:Dingo Page#Fragment]]',
			'Zebra'
		];

		yield [
			'Gendered namespace, lowercase page name',
			$german, null,
			'[[Benutzerin:dingo Page]]',
			'Benutzerin:dingo Page'
		];

		yield [
			'Gendered namespace, other link text',
			$german, null,
			'[[Benutzerin:Dingo Page|Coyote]]',
			'Coyote'
		];

		yield [
			'Gendered namespace, male form, owner is female',
			$german, 'female',
			'[[Benutzer:Dingo Page]]',
			'Zebra'
		];

		yield [
			'Gendered namespace, female form, owner is female',
			$german, 'female',
			'[[Benutzerin:Dingo Page]]',
			'Zebra'
		];

		yield [
			'Gendered namespace, canonical name, owner is female',
			$german, 'female',
			'[[User:Dingo Page]]',
			'Zebra'
		];

		$alias = [ 'NamespaceAliases' => [ 'U' => NS_USER ] ];

		yield [
			'Namespace alias',
			$alias, null,
			'[[U:Dingo Page]]',
			'Zebra'
		];

		yield [
			'Namespace alias, other link text',
			$alias, null,
			'[[U:Dingo Page|Coyote]]',
			'Coyote'
		];
	}

	/**
	 * @dataProvider provideTestTableOfContentsWithParsers
	 */
	public function testTableOfContents( $testName, $wikitext, $expectedLines, $useParsoid ) {
		$user = $this->getTestSysop()->getUser();
		$this->editPage( 'Dingo TOC Page', '{{DISPLAYTITLE:Zebra}}' );
		$this->editPage( 'Sable TOC Page', '{{DISPLAYTITLE:<span class="striped" dir="ltr">Zebra</span> Coyote}}' );
		$this->editPage( 'Elephant TOC Page', 'Content' );
		Title::clearCaches();

		$title = Title::newFromText( 'Test Page' );
		RequestContext::getMain()->setTitle( $title );
		$parserOptions = new ParserOptions( $user );
		$parserOptions->setUseParsoid( $useParsoid );
		$contentRenderer = $this->getServiceContainer()->getContentRenderer();
		$parserOutput = $contentRenderer->getParserOutput(
			new WikitextContent( "__FORCETOC__\n" . $wikitext ), $title->toPageIdentity(), null, $parserOptions
		);
		$getLines = static fn ( $po ) => array_map(
			static fn ( $section ) => $section->line,
			$po->getTOCData()->getSections()
		);
		$this->assertSame(
			$expectedLines,
			$getLines( $parserOutput->runOutputPipeline( $parserOptions ) ),
			$testName
		);
		if ( !$useParsoid ) {
			// The legacy parser output itself has the lines, which the sidebar
			// table of contents of skins such as Vector 2022 uses on MediaWiki 1.43
			$this->assertSame( $expectedLines, $getLines( $parserOutput ), $testName );
		}
	}

	public static function provideTestTableOfContentsWithParsers() {
		return self::withParsers( self::provideTestTableOfContents() );
	}

	public static function provideTestTableOfContents() {
		yield [
			'Heading with link to page with display title',
			'== [[Dingo TOC Page]] ==',
			[ 'Zebra' ]
		];

		yield [
			'Heading with text and link to page with display title',
			"== ''Striped'' [[Dingo TOC Page]] here ==",
			[ '<i>Striped</i> Zebra here' ]
		];

		yield [
			'Heading with link to page with display title with markup',
			'== [[Sable TOC Page]] ==',
			[ '<span dir="ltr">Zebra</span> Coyote' ]
		];

		yield [
			'Heading with link text to page with display title',
			'== [[Dingo TOC Page|Custom]] ==',
			[ 'Custom' ]
		];

		yield [
			'Heading with link to page without display title',
			'== Before [[Elephant TOC Page]] after ==',
			[ 'Before Elephant TOC Page after' ]
		];

		yield [
			'Headings with and without links',
			"== Plain ==\n=== [[Dingo TOC Page]] ===\n== [[Elephant TOC Page]] ==\n== [[Dingo TOC Page]] ==",
			[ 'Plain', 'Zebra', 'Elephant TOC Page', 'Zebra' ]
		];
	}

	/**
	 * @dataProvider provideTestSelfLinksWithParsers
	 */
	public function testSelfLinks( $testName, $titleText, $wikitext, $expectedLinkText, $useParsoid ) {
		Title::clearCaches();
		$wikiPageFactory = $this->getServiceContainer()->getWikiPageFactory();

		$user = $this->getTestSysop()->getUser();
		$title = Title::newFromText( $titleText );
		$content = new WikitextContent( $wikitext );

		$page = $wikiPageFactory->newFromTitle( $title );
		$updater = $page->newPageUpdater( $user );
		$updater->setContent( 'main', $content );
		$updater->saveRevision(
			CommentStoreComment::newUnsavedComment( 'new test page' ),
			EDIT_AUTOSUMMARY
		);

		$parserOptions = new ParserOptions( $user );
		$parserOptions->setRemoveComments( true );
		$parserOptions->setUseParsoid( $useParsoid );
		$contentRenderer = $this->getServiceContainer()->getContentRenderer();
		$parserOutput = $contentRenderer->getParserOutput( $content, $title->toPageIdentity(), null, $parserOptions );
		$actual = $parserOutput->runOutputPipeline( $parserOptions )->getContentHolderText();

		$this->assertStringContainsString( '>' . $expectedLinkText . '</a>', $actual, $testName );
	}

	public static function provideTestSelfLinksWithParsers() {
		return self::withParsers( self::provideTestSelfLinks() );
	}

	public static function provideTestSelfLinks() {
		// self link to content page without display title

		yield [
			'Self link to page without display title, no link text',
			'Snake Page',
			'[[Snake Page]]',
			'Snake Page'
		];

		yield [
			'Self link to page without display title, lower case page title, no link text',
			'Snake Page',
			'[[snake Page]]',
			'snake Page'
		];

		yield [
			'Self link to page without display title, fragment, no link text',
			'Snake Page',
			'[[Snake Page#Fragment]]',
			'Snake Page#Fragment'
		];

		yield [
			'Self link to page without display title, fragment only, no link text',
			'Snake Page',
			'[[#Fragment]]',
			'#Fragment'
		];

		yield [
			'Self link to page without display title, page name link text',
			'Snake Page',
			'[[Snake Page|Snake Page]]',
			'Snake Page'
		];

		yield [
			'Self link to page without display title, page name with underscores link text',
			'Snake Page',
			'[[Snake Page|Snake_Page]]',
			'Snake_Page'
		];

		yield [
			'Self link to page without display title, lowercase page name, page name link text',
			'Snake Page',
			'[[snake Page|Snake Page]]',
			'Snake Page'
		];

		yield [
			'Self link to page without display title, lowercase page name, lowercase page name link text',
			'Snake Page',
			'[[snake Page|snake Page]]',
			'snake Page'
		];

		yield [
			'Self link to page without display title, lowercase page name link text',
			'Snake Page',
			'[[Snake Page|snake Page]]',
			'snake Page'
		];

		yield [
			'Self link to page without display title, other link text',
			'Snake Page',
			'[[Snake Page|Coyote]]',
			'Coyote'
		];

		yield [
			'Self link to page without display title, lowercase page name, other link text',
			'Snake Page',
			'[[snake Page|Coyote]]',
			'Coyote'
		];

		// self link to content page with display title

		yield [
			'Self link to page with display title, no link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[Sable Page]]',
			'Zebra'
		];

		yield [
			'Self link to page with display title, lower case page title, no link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[sable Page]]',
			'sable Page'
		];

		yield [
			'Self link to page with display title, fragment, no link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[Sable Page#Fragment]]',
			'Zebra'
		];

		yield [
			'Self link to page with display title, fragment only, no link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[#Fragment]]',
			'#Fragment'
		];

		yield [
			'Self link to page with display title, page name link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[Sable Page|Sable Page]]',
			'Zebra'
		];

		yield [
			'Self link to page with display title, page name with underscores link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[Sable Page|Sable_Page]]',
			'Zebra'
		];

		yield [
			'Self link to page with display title, lowercase page name, page name link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[sable Page|Sable Page]]',
			'Zebra'
		];

		yield [
			'Self link to page with display title, lowercase page name, lowercase page name link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[sable Page|sable Page]]',
			'sable Page'
		];

		yield [
			'Self link to page with display title, lowercase page name link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[Sable Page|sable Page]]',
			'sable Page'
		];

		yield [
			'Self link to page with display title, other link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[Sable Page|Coyote]]',
			'Coyote'
		];

		yield [
			'Self link to page with display title, lowercase page name, other link text',
			'Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[sable Page|Coyote]]',
			'Coyote'
		];

		yield [
			'Self link to page with ampersand and display title, no link text',
			'Ant & Sable Page',
			'{{DISPLAYTITLE:Zebra}}[[Ant & Sable Page]]',
			'Zebra'
		];
	}

	/**
	 * @dataProvider provideTestCategoryLinks
	 */
	public function testCategoryLinks( $testName, $titleText, $wikitext, $extraPages, $expectedLinkText ) {
		Title::clearCaches();
		$wikiPageFactory = $this->getServiceContainer()->getWikiPageFactory();

		$user = $this->getTestSysop()->getUser();
		foreach ( $extraPages as $extraTitle => $extraWikitext ) {
			$page = $wikiPageFactory->newFromTitle( Title::newFromText( $extraTitle ) );
			$updater = $page->newPageUpdater( $user );
			$updater->setContent( 'main', new WikitextContent( $extraWikitext ) );
			$updater->saveRevision(
				CommentStoreComment::newUnsavedComment( 'new test page' ),
				EDIT_AUTOSUMMARY
			);
		}

		$title = Title::newFromText( $titleText );
		$context = new RequestContext();
		$context->setTitle( $title );
		$context->setUser( $user );
		$output = $context->getOutput();
		$output->addWikiTextAsContent( $wikitext );
		$links = $output->getCategoryLinks();
		// there is only one link in these cases, but it's wrapped up in a 2d array
		$actual = array_values( array_values( $links )[0] )[0];

		$this->assertStringContainsString( '>' . $expectedLinkText . '</a>', $actual, $testName );
	}

	public static function provideTestCategoryLinks() {
		// link to category page without display title
		$extraPages = [
			'Category:Elephant Category' => 'Content'
		];

		yield [
			'Link to category page without display title, no link text',
			'Test Page',
			'[[Category:Elephant Category]]',
			$extraPages,
			'Elephant Category'
		];

		yield [
			'Link to category page without display title, lower case page title, no link text',
			'Test Page',
			'[[Category:elephant Category]]',
			$extraPages,
			'Elephant Category'
		];

		// link to category page with display title
		$extraPages = [
			'Category:Dingo Category' => '{{DISPLAYTITLE:Zebra}}'
		];

		yield [
			'Link to category page with display title, no link text',
			'Test Page',
			'[[Category:Dingo Category]]',
			$extraPages,
			'Zebra'
		];

		yield [
			'Link to category page with display title, lower case page title, no link text',
			'Test Page',
			'[[Category:dingo Category]]',
			$extraPages,
			'Zebra'
		];

		// link to category page with display title that starts with the namespace
		$extraPages = [
			'Category:Sable Category' => "{{DISPLAYTITLE:Category:''Zebra''}}",
			'Category:Snake Category' => '{{DISPLAYTITLE:Kategorie: Zebra}}'
		];

		yield [
			'Link to category page with display title that starts with the namespace, no link text',
			'Test Page',
			'[[Category:Sable Category]]',
			$extraPages,
			'<i>Zebra</i>'
		];

		yield [
			'Link to category page with display title that starts with a word that is not a namespace, no link text',
			'Test Page',
			'[[Category:Snake Category]]',
			$extraPages,
			'Kategorie: Zebra'
		];
	}

	/**
	 * @dataProvider provideTestNoFollowRedirectWithParsers
	 */
	public function testNoFollowRedirect( $testName, $wikitext, $useParsoid ) {
		$this->overrideConfigValue( 'DisplayTitleFollowRedirects', false );
		Title::clearCaches();
		$wikiPageFactory = $this->getServiceContainer()->getWikiPageFactory();

		$extraPages = [
			'Dingo Page' => '{{DISPLAYTITLE:Zebra}}',
			'Redirect To Dingo Page' => '#REDIRECT [[Dingo Page]]'
		];

		$user = $this->getTestSysop()->getUser();
		foreach ( $extraPages as $extraTitle => $extraWikitext ) {
			$page = $wikiPageFactory->newFromTitle( Title::newFromText( $extraTitle ) );
			$updater = $page->newPageUpdater( $user );
			$updater->setContent( 'main', new WikitextContent( $extraWikitext ) );
			$updater->saveRevision(
				CommentStoreComment::newUnsavedComment( 'new test page' ),
				EDIT_AUTOSUMMARY
			);
		}

		$title = Title::newFromText( 'Test Page' );
		$content = new WikitextContent( $wikitext );
		$parserOptions = new ParserOptions( $user );
		$parserOptions->setRemoveComments( true );
		$parserOptions->setUseParsoid( $useParsoid );
		$contentRenderer = $this->getServiceContainer()->getContentRenderer();
		$parserOutput = $contentRenderer->getParserOutput( $content, $title->toPageIdentity(), null, $parserOptions );
		$actual = $parserOutput->runOutputPipeline( $parserOptions )->getContentHolderText();

		$this->assertStringNotContainsString( '>Zebra</a>', $actual, $testName );
	}

	public static function provideTestNoFollowRedirectWithParsers() {
		return self::withParsers( self::provideTestNoFollowRedirect() );
	}

	public static function provideTestNoFollowRedirect() {
		// link to redirect to content page with display title
		yield [
			'Redirect to page with display title, no link text',
			'[[Redirect To Dingo Page]]'
		];

		yield [
			'Redirect to page with display title, fragment, no link text',
			'[[Redirect To Dingo Page#Fragment]]'
		];

		yield [
			'Redirect to page with display title, page name link text',
			'[[Redirect To Dingo Page|Redirect To Dingo Page]]'
		];

		yield [
			'Redirect to page with display title, page name with underscores link text',
			'[[Redirect To Dingo Page|Redirect_To_Dingo_Page]]'
		];

		yield [
			'Redirect to page with display title, lowercase page name, page name link text',
			'[[redirect To Dingo Page|Redirect To Dingo Page]]'
		];
	}

	/**
	 * @dataProvider provideTestExcludeLinksToNamespacesWithParsers
	 */
	public function testExcludeLinksToNamespaces(
		$testName, $titleText, $wikitext, $extraPages, $expectedLinkText, $useParsoid
	) {
		$this->overrideConfigValue( 'DisplayTitleExcludeLinksToNamespaces', [ NS_USER ] );
		Title::clearCaches();
		$wikiPageFactory = $this->getServiceContainer()->getWikiPageFactory();

		$user = $this->getTestSysop()->getUser();
		foreach ( $extraPages as $extraTitle => $extraWikitext ) {
			$page = $wikiPageFactory->newFromTitle( Title::newFromText( $extraTitle ) );
			$updater = $page->newPageUpdater( $user );
			$updater->setContent( 'main', new WikitextContent( $extraWikitext ) );
			$updater->saveRevision(
				CommentStoreComment::newUnsavedComment( 'new test page' ),
				EDIT_AUTOSUMMARY
			);
		}

		$title = Title::newFromText( $titleText );
		$content = new WikitextContent( $wikitext );
		$parserOptions = new ParserOptions( $user );
		$parserOptions->setRemoveComments( true );
		$parserOptions->setUseParsoid( $useParsoid );
		$contentRenderer = $this->getServiceContainer()->getContentRenderer();
		$parserOutput = $contentRenderer->getParserOutput( $content, $title->toPageIdentity(), null, $parserOptions );
		$actual = $parserOutput->runOutputPipeline( $parserOptions )->getContentHolderText();

		$this->assertStringContainsString( '>' . $expectedLinkText . '</a>', $actual, $testName );
	}

	public static function provideTestExcludeLinksToNamespacesWithParsers() {
		return self::withParsers( self::provideTestExcludeLinksToNamespaces() );
	}

	public static function provideTestExcludeLinksToNamespaces() {
		// link to user page with display title
		$extraPages = [
			'User:Dingo Page' => '{{DISPLAYTITLE:Zebra}}'
		];

		yield [
			'Link to user page with display title, no link text',
			'Test Page',
			'[[User:Dingo Page]]',
			$extraPages,
			'User:Dingo Page'
		];

		yield [
			'Link to user page with display title, lower case page title, no link text',
			'Test Page',
			'[[User:dingo Page]]',
			$extraPages,
			'User:dingo Page'
		];

		yield [
			'Link to user page with display title, fragment, no link text',
			'Test Page',
			'[[User:Dingo Page#Fragment]]',
			$extraPages,
			'User:Dingo Page#Fragment'
		];

		yield [
			'Link to user page with display title, page name link text',
			'Test Page',
			'[[User:Dingo Page|User:Dingo Page]]',
			$extraPages,
			'User:Dingo Page'
		];

		yield [
			'Link to user page with display title, page name with underscores link text',
			'Test Page',
			'[[User:Dingo Page|User:Dingo_Page]]',
			$extraPages,
			'User:Dingo_Page'
		];

		yield [
			'Link to user page with display title, lowercase page name, page name link text',
			'Test Page',
			'[[User:dingo Page|User:Dingo Page]]',
			$extraPages,
			'User:Dingo Page'
		];

		yield [
			'Link to user page with display title, lowercase page name, lowercase page name link text',
			'Test Page',
			'[[User:dingo Page|User:dingo Page]]',
			$extraPages,
			'User:dingo Page'
		];

		yield [
			'Link to user page with display title, lowercase page name link text',
			'Test Page',
			'[[User:Dingo Page|User:dingo Page]]',
			$extraPages,
			'User:dingo Page'
		];

		yield [
			'Link to user page with display title, other link text',
			'Test Page',
			'[[User:Dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];

		yield [
			'Link to user page with display title, lowercase page name, other link text',
			'Test Page',
			'[[User:dingo Page|Coyote]]',
			$extraPages,
			'Coyote'
		];
	}

	/**
	 * Run each case with the legacy parser and with Parsoid.
	 *
	 * @param iterable $cases
	 * @return Generator
	 */
	private static function withParsers( iterable $cases ) {
		foreach ( $cases as $case ) {
			yield $case[0] . ' (legacy parser)' => [ ...$case, false ];
			yield $case[0] . ' (Parsoid)' => [ ...$case, true ];
		}
	}
}
