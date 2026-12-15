<?php

/**
 * @group Templates
 * @covers \StandardWikitext::fixTemplates
 */
class TemplatesTest extends MediaWikiUnitTestCase {

	public function testFixInlineTemplates(): void {
		// No changes
		$this->assertEquals( "{{foo}}", StandardWikitext::fixTemplates( "{{foo}}" ) );
		$this->assertEquals( "{{Foo}}", StandardWikitext::fixTemplates( "{{Foo}}" ) );
		$this->assertEquals( "{{Foo|a=b}}", StandardWikitext::fixTemplates( "{{Foo|a=b}}" ) );
		$this->assertEquals( "{{foo|a|b=c|d}}", StandardWikitext::fixTemplates( "{{foo|a|b=c|d}}" ) );

		// Spacing
		$this->assertEquals( "{{Foo|a=b}}", StandardWikitext::fixTemplates( "{{Foo | a = b}}" ) );
		$this->assertEquals( "{{Foo|a=b}}", StandardWikitext::fixTemplates( "{{ Foo | a = b }}" ) );

		// Title
		$this->assertEquals( "{{Foo bar|a=b}}", StandardWikitext::fixTemplates( "{{Foo_bar|a=b}}" ) );
		$this->assertEquals( "{{Foo|a=b}}", StandardWikitext::fixTemplates( "{{Template:Foo|a=b}}" ) );
	}

	public function testFixBlockTemplates(): void {
		// No changes
		$this->assertEquals( "{{Foo\n| a = b\n}}", StandardWikitext::fixTemplates( "{{Foo\n| a = b\n}}" ) );
		$this->assertEquals( "{{Foo\n| a = \n*b\n*c\n}}", StandardWikitext::fixTemplates( "{{Foo\n| a = \n*b\n*c\n}}" ) );

		// Spacing
		$this->assertEquals( "{{Foo\n| a = b\n}}", StandardWikitext::fixTemplates( "{{Foo\n|a=b\n}}" ) );
		$this->assertEquals( "{{Foo\n| a = b\n| c\n}}", StandardWikitext::fixTemplates( "{{Foo\n|a=b\n|c\n}}" ) );
		$this->assertEquals( "{{Foo\n| a = b\n| c = d\n}}", StandardWikitext::fixTemplates( "{{Foo\n|a=b\n|c=d\n}}" ) );

		// Title
		$this->assertEquals( "{{Foo\n| a = b\n}}", StandardWikitext::fixTemplates( "{{foo\n| a = b\n}}" ) );
		$this->assertEquals( "{{Foo\n| a = b\n}}", StandardWikitext::fixTemplates( "{{template: foo\n| a = b\n}}" ) );

		// Lists
		$this->assertEquals( "{{Foo\n| a = \n*b\n*c\n}}", StandardWikitext::fixTemplates( "{{Foo\n| a = *b\n*c\n}}" ) );
		$this->assertEquals( "{{Foo\n| a = \n*b\n*c\n}}", StandardWikitext::fixTemplates( "{{Foo\n| a = \n\n*b\n*c\n\n}}" ) );
	}
}
