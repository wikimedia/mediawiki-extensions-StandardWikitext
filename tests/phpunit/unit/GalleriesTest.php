<?php

/**
 * @group Galleries
 * @covers \StandardWikitext::fixGalleries
 */
class GalleriesTest extends MediaWikiUnitTestCase {

	public function testFixGalleries(): void {
		// No changes
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nFile:Foo.jpg\n</gallery>" ) );

		// Filenames
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nFoo.jpg\n</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nImage:Foo.jpg\n</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo bar.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nImage:_foo_bar.jpg\n</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\nFile:Bar.png\nFile:Baz.gif\n</gallery>", StandardWikitext::fixGalleries( "<gallery>\nFile:Foo.jpg\nImage:Bar.png\nbaz.gif\n</gallery>" ) );

		// Spacing
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>Foo.jpg</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\nFile:Bar.png\nFile:Baz.gif\n</gallery>", StandardWikitext::fixGalleries( "<gallery>File:Foo.jpg\nFile:Bar.png\nFile:Baz.gif</gallery>" ) );

		// Params
		$this->assertEquals( "<gallery>\nFile:Foo.jpg\n</gallery>", StandardWikitext::fixGalleries( "<gallery>File:Foo.jpg|alt=|thumb|500px|right</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo.jpg|link=Bar\n</gallery>", StandardWikitext::fixGalleries( "<gallery>File:Foo.jpg|link=[[bar|baz]]</gallery>" ) );
		$this->assertEquals( "<gallery>\nFile:Foo.jpg|link=https://bar.com\n</gallery>", StandardWikitext::fixGalleries( "<gallery>File:Foo.jpg|link=[https://bar.com baz]</gallery>" ) );
	}
}
