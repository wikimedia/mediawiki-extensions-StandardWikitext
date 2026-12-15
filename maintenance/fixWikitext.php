<?php

$IP = getenv( 'MW_INSTALL_PATH' );
if ( $IP === false ) {
	$IP = __DIR__ . '/../../..';
}
require_once "$IP/maintenance/Maintenance.php";

use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

class FixWikitext extends Maintenance {

	public function execute() {
		global $wgStandardWikitextNamespaces;

		// Get the pages to standardise
		$services = MediaWikiServices::getInstance();
		$dbr = $services->getDBLoadBalancer()->getConnection( DB_REPLICA );
		$pageIds = $dbr->selectFieldValues( 'page', 'page_id', [
			'page_content_model' => CONTENT_MODEL_WIKITEXT,
			'page_namespace' => $wgStandardWikitextNamespaces
		] );
		$wikiPageFactory = $services->getWikiPageFactory();

		foreach ( $pageIds as $pageId ) {
			// Get the working title
			$title = Title::newFromID( $pageId );

			// Get the wikitext
			$wikiPage = $wikiPageFactory->newFromTitle( $title );
			$content = $wikiPage->getContent();
			$wikitext = $content->getText();

			// Check if fixing the wikitext changes anything
			$fixed = StandardWikitext::fixWikitext( $wikitext );
			if ( $fixed === $wikitext ) {
				continue;
			}

			// Save the fixed wikitext
			$this->output( $title->getFullText() );
			StandardWikitext::saveWikitext( $fixed, $wikiPage );
			$this->output( ' .. fixed!' . PHP_EOL );
		}
	}
}

$maintClass = FixWikitext::class;
require_once RUN_MAINTENANCE_IF_MAIN;
