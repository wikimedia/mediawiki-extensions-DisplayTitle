<?php

namespace MediaWiki\Extension\DisplayTitle\Tests;

use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use ParserOptions;

/**
 * @covers \MediaWiki\Extension\DisplayTitle\DisplayTitleLuaLibrary::setDisplayTitle
 * @group Database
 */
class DisplayTitleLuaLibraryTest extends MediaWikiIntegrationTestCase {

	public function setUp(): void {
		parent::setUp();
		$this->markTestSkippedIfExtensionNotLoaded( 'Scribunto' );
		$this->overrideConfigValues( [
			'AllowDisplayTitle' => true,
			'RestrictDisplayTitle' => false
		] );
		$this->editPage(
			'Module:DisplayTitleTest',
			'local p = {}
function p.set( frame )
	return mw.ext.displaytitle.set( frame.args[1], frame.args[2] )
end
return p'
		);
	}

	/**
	 * @dataProvider provideSetDisplayTitle
	 */
	public function testSetDisplayTitle( $wikitext, $expectedDisplayTitle, $expectError ) {
		$parser = $this->getServiceContainer()->getParserFactory()->create();
		$output = $parser->parse(
			$wikitext,
			Title::newFromText( 'Lua Display Title Page' ),
			ParserOptions::newFromAnon()
		);
		$this->assertSame( $expectedDisplayTitle, $output->getPageProperty( 'displaytitle' ) );
		$this->assertSame( $expectError, str_contains( $output->getContentHolderText(), 'class="error"' ) );
	}

	public static function provideSetDisplayTitle() {
		return [
			'Sets the display title' => [
				'{{#invoke:DisplayTitleTest|set|Zebra}}',
				'Zebra',
				false
			],
			'Replaces an earlier display title with an error' => [
				'{{DISPLAYTITLE:Coyote}}{{#invoke:DisplayTitleTest|set|Zebra}}',
				'Zebra',
				true
			],
			'noerror replaces an earlier display title without an error' => [
				'{{DISPLAYTITLE:Coyote}}{{#invoke:DisplayTitleTest|set|Zebra|noerror}}',
				'Zebra',
				false
			],
			'noreplace keeps an earlier display title without an error' => [
				'{{DISPLAYTITLE:Coyote}}{{#invoke:DisplayTitleTest|set|Zebra|noreplace}}',
				'Coyote',
				false
			],
			'noreplace sets the display title if there is none' => [
				'{{#invoke:DisplayTitleTest|set|Zebra|noreplace}}',
				'Zebra',
				false
			],
			'A later magic word with noreplace keeps the display title set from Lua' => [
				'{{#invoke:DisplayTitleTest|set|Zebra}}{{DISPLAYTITLE:Coyote|noreplace}}',
				'Zebra',
				false
			],
		];
	}
}
