<?php

/**
 * @group Galleries
 * @covers \StandardWikitext::fixGalleries
 */
class GalleriesTest extends MediaWikiUnitTestCase {

	public function testFixGalleries(): void {
		// No changes
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nFile:Foo.jpg\n</gallery>" ) );

		// Fix filenames
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nFoo.jpg\n</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nImage:Foo.jpg\n</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo bar.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nImage:_foo_bar.jpg\n</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\nFile:Bar.png\nFile:Baz.gif\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nFile:Foo.jpg\nImage:Bar.png\nbaz.gif\n</gallery>" ) );
	}
}
