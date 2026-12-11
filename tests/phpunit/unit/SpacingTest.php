<?php

/**
 * @group Spacing
 * @covers \StandardWikitext::fixSpacing
 */
class SpacingTest extends MediaWikiUnitTestCase {

	public function testFixSpacing(): void {
		// No changes
		$this->assertEquals( "{{Foo}}", StandardWikitext::fixSpacing( "{{Foo}}" ) );
		$this->assertEquals( "a\n\n{{Foo}}", StandardWikitext::fixSpacing( "a\n\n{{Foo}}" ) );

		// Block templates
		$this->assertEquals( "a\n\n{{Foo\n| bar = {{baz}}\n}}", StandardWikitext::fixSpacing( "a\n{{Foo\n| bar = {{baz}}\n}}" ) );
	}
}
