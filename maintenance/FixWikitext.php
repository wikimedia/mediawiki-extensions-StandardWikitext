<?php

class FixWikitext extends Maintenance {

	public function __construct() {
		parent::__construct();
		$this->requireExtension( 'StandardWikitext' );
		$this->addDescription( 'Standardize the wikitext' );
		$this->addOption( 'namespace', 'Comma-separated list of namespace numbers to standardize', false, true );
		$this->addOption( 'all', 'Standardize the wikitext of all the pages in the specified namespaces' );
	}

	public function execute() {
		// Get the namespace to standardize
		$namespace = $this->getOption( 'namespace' );
		if ( $namespace ) {
			$namespace = explode( ',', $namespace );
			$namespace = array_map( 'trim', $namespace );
		} else {
			$config = $this->getConfig();
			$namespace = $config->get( 'StandardWikitextNamespaces' );
		}

		// Get the pages to standardise
		$dbr = $this->getReplicaDB();
		$pageIds = $dbr->newSelectQueryBuilder()
			->select( 'page_id' )
			->from( 'page' )
			->where( [
				'page_content_model' => CONTENT_MODEL_WIKITEXT,
				'page_namespace' => $namespace,
				'page_is_redirect' => 0
			] )
			->caller( __METHOD__ )
			->fetchFieldValues();
		$services = $this->getServiceContainer();
		$titleFactory = $services->getTitleFactory();
		$wikiPageFactory = $services->getWikiPageFactory();

		foreach ( $pageIds as $pageId ) {
			// Get the working title
			$title = $titleFactory->newFromID( $pageId );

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
			$this->output( $title->getFullURL() );
			StandardWikitext::saveWikitext( $fixed, $wikiPage );
			$this->output( ' .. fixed!' . PHP_EOL );

			if ( !$this->getOption( 'all' ) ) {
				break;
			}
		}
	}
}

$maintClass = FixWikitext::class;
