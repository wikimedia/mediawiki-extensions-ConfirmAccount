<?php
namespace MediaWiki\Extension\ConfirmAccount\Page;

use MediaWiki\Extension\ConfirmAccount\ConfirmAccount;
use MediaWiki\Extension\ConfirmAccount\UserAccountRequest;
use MediaWiki\Html\Html;
use MediaWiki\HTMLForm\HTMLForm;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWiki\User\UserGroupManager;
use MediaWiki\User\UserGroupMembership;
use MediaWiki\User\UserIdentityLookup;
use PermissionsError;
use stdClass;
use Wikimedia\Rdbms\ILoadBalancer;

class UserCredentials extends SpecialPage {
	/** @var string */
	protected $target;
	/** @var string|null */
	protected $file;

	private ILoadBalancer $loadBalancer;
	private UserGroupManager $userGroupManager;
	private UserIdentityLookup $userIdentityLookup;

	public function __construct(
		ILoadBalancer $loadBalancer,
		UserGroupManager $userGroupManager,
		UserIdentityLookup $userIdentityLookup
	) {
		parent::__construct( 'UserCredentials' );
		$this->loadBalancer = $loadBalancer;
		$this->userGroupManager = $userGroupManager;
		$this->userIdentityLookup = $userIdentityLookup;
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return 'lookupcredentials';
	}

	/** @inheritDoc */
	public function userCanExecute( User $user ) {
		return $this->getConfig()->get( 'ConfirmAccountSaveInfo' ) &&
			parent::userCanExecute( $user );
	}

	/** @inheritDoc */
	public function execute( $par ) {
		$out = $this->getOutput();
		$request = $this->getRequest();

		if ( !$this->userCanExecute( $this->getUser() ) ) {
			throw new PermissionsError( 'lookupcredentials' );
		}

		$this->setHeaders();

		# A target user
		$this->target = $request->getText( 'target' );
		# Attachments
		$this->file = $request->getVal( 'file' );

		if ( $this->file ) {
			$this->showFile( $this->file );
		} elseif ( $this->target ) {
			$this->showForm();
			$this->showCredentials();
		} else {
			$this->showForm();
		}
		$out->addModules( 'ext.confirmAccount' ); // CSS
	}

	private function showForm() {
		$username = str_replace( '_', ' ', $this->target );
		$formDescriptor = [
			'user' => [
				'type' => 'user',
				'id' => 'wpUsername',
				'name' => 'target',
				'label' => $this->msg( 'usercredentials-user' )->escaped(),
				'size' => 35,
				'value' => $username
			]
		];

		$htmlForm = HTMLForm::factory( 'ooui', $formDescriptor, $this->getContext() );
		$htmlForm
			->addHiddenField( 'title', $this->getPageTitle()->getPrefixedText() )
			->setAction( $this->getConfig()->get( 'Script' ) )
			->setMethod( 'get' )
			->setName( 'stablization' )
			->setSubmitTextMsg( 'go' )
			->setWrapperLegend( $this->msg( 'usercredentials-leg' )->escaped() )
			->prepareForm()
			->displayForm( false );
	}

	private function showCredentials() {
		$reqUser = $this->getUser();
		$out = $this->getOutput();

		$titleObj = SpecialPage::getTitleFor( 'UserCredentials' );

		$row = $this->getAccountData();
		if ( !$row ) {
			$out->addHTML( $this->msg( 'usercredentials-badid' )->escaped() );
			return;
		}

		$out->addWikiMsg( 'usercredentials-text' );

		$user = User::newFromName( $this->target );

		$list = [];
		foreach ( $this->userGroupManager->getUserGroups( $user ) as $group ) {
			$list[] = UserGroupMembership::getLink(
				$group, $this->getContext(), 'html', $user->getName() );
		}

		$grouplist = '';
		if ( count( $list ) > 0 ) {
			$grouplist = '<tr><td>' . $this->msg(
				'usercredentials-member'
			)->escaped() . '</td><td>' . implode( ', ', $list ) . '</td></tr>';
		}

		$form  = "<fieldset>";
		$form .= '<legend>' . $this->msg( 'usercredentials-leg-user' )->escaped() . '</legend>';
		$form .= '<table style="padding:4px;">';
		$form .= "<tr><td>" . $this->msg( 'username' )->escaped() . "</td>";
		$linkRenderer = $this->getLinkRenderer();
		$form .= "<td>" . $linkRenderer->makeLink(
			$user->getUserPage(),
			$user->getUserPage()->getText()
		) . "</td></tr>\n";

		$econf = $row->acd_email_authenticated ? ' <strong>' . $this->msg(
			'confirmaccount-econf'
		)->escaped() . '</strong>' : '';
		$form .= "<tr><td>" . $this->msg( 'usercredentials-email' )->escaped() . "</td>";
		$form .= "<td>" . htmlspecialchars( $row->acd_email ) . $econf . "</td></tr>\n";

		$form .= $grouplist;

		$form .= '</table></fieldset>';

		$areaSet = UserAccountRequest::expandAreas( $row->acd_areas );

		$userAreas = ConfirmAccount::getUserAreaConfig();
		if ( count( $userAreas ) > 0 ) {
			$form .= '<fieldset>';
			$form .= '<legend>' . $this->msg( 'confirmaccount-leg-areas' )->escaped() . '</legend>';

			$form .= "<div style='height:150px; overflow:scroll; background-color:#f9f9f9;'>";
			$form .= "<table style='border-spacing: 5px; padding: 0px; background-color: #f9f9f9;'>
			<tr style='vertical-align: top;'>";
			$count = 0;

			foreach ( $userAreas as $name => $conf ) {
				$count++;
				if ( $count > 5 ) {
					$form .= "</tr><tr style='vertical-align: top;'>";
					$count = 1;
				}
				$formName = "wpArea-" . htmlspecialchars( str_replace( ' ', '_', $name ) );
				if ( $conf['project'] != '' ) {
					$linkRenderer = $this->getLinkRenderer();
					$pg = $linkRenderer->makeKnownLink(
						Title::newFromText( $name ),
						$this->msg( 'requestaccount-info' )->text()
					);
				} else {
					$pg = '';
				}
				$isChecked = in_array( $formName, $areaSet );
				$checkbox = Html::check(
					$formName,
					$isChecked,
					[
						'id' => $formName,
						'disabled' => 'disabled'
					]
				);
				$label = Html::label( $name, $formName );
				$form .= "<td>" . $checkbox . ' ' . $label . " {$pg}</td>\n";
			}
			$form .= "</tr></table></div>";
			$form .= '</fieldset>';
		}

		$form .= '<fieldset>';
		$form .= '<legend>' . $this->msg( 'usercredentials-leg-person' )->escaped() . '</legend>';
		$form .= '<table style="padding:4px;">';
		$form .= "<tr><td>" . $this->msg( 'usercredentials-real' )->escaped() . "</td>";
		$form .= "<td>" . htmlspecialchars( $row->acd_real_name ) . "</td></tr>\n";
		$form .= '</table>';
		$form .= "<p>" . $this->msg( 'usercredentials-bio' )->escaped() . "</p>";
		$form .= "<p><textarea readonly='readonly' name='wpBio'
		id='wpNewBio' rows='10' cols='80' style='width: 100%'>" .
			htmlspecialchars( $row->acd_bio ) .
			"</textarea></p>\n";
		$form .= '</fieldset>';

		$form .= '<fieldset>';
		$form .= '<legend>' . $this->msg( 'usercredentials-leg-other' )->escaped() . '</legend>';
		if ( $this->hasItem( 'CV' ) || $this->hasItem( 'Notes' ) || $this->hasItem( 'Links' ) ) {
			$form .= '<p>' . $this->msg( 'usercredentials-attach' )->escaped() . ' ';
			if ( $row->acd_filename ) {
				$linkRenderer = $this->getLinkRenderer();
				$form .= $linkRenderer->makeKnownLink(
					$titleObj,
					$row->acd_filename,
					[],
					[ 'file' => $row->acd_storage_key ]
				);
			} else {
				$form .= $this->msg( 'confirmaccount-none-p' )->escaped();
			}
			$form .= "</p><p>" . $this->msg( 'usercredentials-notes' )->escaped() . "</p>\n";
			$form .= "<p><textarea readonly='readonly' name='wpNotes'
			id='wpNotes' rows='3' cols='80' style='width: 100%'>" .
				htmlspecialchars( $row->acd_notes ) .
				"</textarea></p>\n";
			$form .= "<p>" . $this->msg( 'usercredentials-urls' )->escaped() . "</p>\n";
			$form .= ConfirmAccountsPage::parseLinks( $row->acd_urls );
		}
		$form .= '</fieldset>';

		if ( $reqUser->isAllowed( 'requestips' ) ) {
			$form .= '<fieldset>';
			$form .= '<legend>' . $this->msg( 'usercredentials-leg-ip' )->escaped() . '</legend>';
			$form .= "<p>" . $this->msg( 'usercredentials-ip' )->escaped() .
				" " . htmlspecialchars( $row->acd_ip ) . "</p>\n";
			if ( $row->acd_xff ) {
				$form .= "<p>" . $this->msg( 'usercredentials-xff' )->escaped() .
					" " . htmlspecialchars( $row->acd_xff ) . "</p>\n";
			}
			if ( $row->acd_agent ) {
				$form .= "<p>" . $this->msg( 'usercredentials-agent' )->escaped() .
					" " . htmlspecialchars( $row->acd_agent ) . "</p>\n";
			}
			$form .= '</fieldset>';
		}

		$out->addHTML( $form );
	}

	/**
	 * @param string $name
	 * @return bool
	 */
	protected function hasItem( $name ) {
		return $this->getConfig()->get( 'ConfirmAccountRequestFormItems' )[$name]['enabled'];
	}

	/**
	 * Show a private file requested by the visitor.
	 * @param string $key
	 */
	private function showFile( $key ) {
		$confirmAccountFSRepos = $this->getConfig()->get( 'ConfirmAccountFSRepos' );

		$out = $this->getOutput();
		$request = $this->getRequest();

		$out->disable();

		# We mustn't allow the output to be Squid cached, otherwise
		# if an admin previews a private image, and it's cached, then
		# a user without appropriate permissions can toddle off and
		# nab the image, and Squid will serve it
		$request->response()->header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', 0 ) . ' GMT' );
		$request->response()->header( 'Cache-Control: no-cache, no-store, max-age=0, must-revalidate' );
		$request->response()->header( 'Pragma: no-cache' );

		$repo = ConfirmAccount::getFileRepo( $confirmAccountFSRepos['accountcreds'] );
		$path = $repo->getZonePath( 'public' ) . '/' .
			UserAccountRequest::relPathFromKey( $key );

		$repo->streamFileWithStatus( $path );
	}

	/**
	 * @return stdClass|false
	 */
	private function getAccountData() {
		$userIdentity = $this->userIdentityLookup->getUserIdentityByName( $this->target );
		if ( !$userIdentity || !$userIdentity->isRegistered() ) {
			return false;
		}
		# For now, just get the first revision...
		$dbr = $this->loadBalancer->getConnection( DB_REPLICA );
		$row = $dbr->selectRow( 'account_credentials', '*',
			[ 'acd_user_id' => $userIdentity->getId() ],
			__METHOD__,
			[ 'ORDER BY' => 'acd_user_id,acd_id ASC' ] );
		return $row;
	}

	/** @inheritDoc */
	protected function getGroupName() {
		return 'users';
	}
}
