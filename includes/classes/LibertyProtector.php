<?php
/**
 * protector package limits content based on user role
 *
 * @copyright (c) 2004-15 bitweaver.org
 * @package protector
 */

/**
 * required setup
 */
namespace Bitweaver\Liberty;

/**
 * Protector class to illustrate best practices when creating a new bitweaver package that
 * builds on core bitweaver functionality, such as the Liberty CMS engine
 *
 * @package protector
 */
class LibertyProtector extends LibertyBase {

	/**
	* During initialisation, be sure to call our base constructors
	**/
	public function __construct( $pContentId=0 ) {
		$this->mContentId = $pContentId ;
		parent::__construct();
	}

	/**
	* Update the liberty_content_role_map table with corrected role_id(s).
	* 
	* In -1 for anonymouse is not stored, switching content to anonymouse will clear array
	*  
	* @param object $pParamHash
	*/
	public function storeProtection( &$pParamHash ) {
		global $gBitSystem;
		if( isset( $pParamHash['protector']['role_id'] ) && \Bitweaver\BitBase::verifyId( $pParamHash['content_id'] ) ) {
			$this->mDb->query( "DELETE FROM `".BIT_DB_PREFIX."liberty_content_role_map` WHERE `content_id`=?", [ $pParamHash['content_id'] ] );
			if( $gBitSystem->isFeatureActive( 'protector_single_role' ) ) {
				// is_numeric guard added 2026-09-03 - a null role_id was reaching this INSERT,
				// fatalling on liberty_content_role_map's NOT NULL column. Real source was
				// fisheye/edit.php's own GetOne()!==false check (GetOne() returns null, not
				// false, on no matching row - fixed there too), but this guard stays as
				// defense-in-depth against any other caller making the same mistake.
				if( is_numeric( $pParamHash['protector']['role_id'] ) && $pParamHash['protector']['role_id'] != -1 )
					$this->mDb->query( "INSERT INTO `".BIT_DB_PREFIX."liberty_content_role_map` ( `role_id`, `content_id` ) VALUES ( ?, ? )", [ $pParamHash['protector']['role_id'], $pParamHash['content_id'] ] );
			} else {
				foreach( $pParamHash['protector']['role_id'] AS $roleId ) {
					if( is_numeric( $roleId ) && $roleId != -1 )
						$this->mDb->query( "INSERT INTO `".BIT_DB_PREFIX."liberty_content_role_map` ( `role_id`, `content_id` ) VALUES ( ?, ? )", [ $roleId, $pParamHash['content_id'] ] );
				}
			}
		}
		return \count( $this->mErrors ) == 0;
	}

	/**
	* Give many content items the same role(s) in one go: their rows in liberty_content_role_map are deleted and the new ones inserted, a statement per
	* role for each block of items rather than a pair per item. $pRoleValue is what storeProtection() takes for 'role_id' - a single role in single-role
	* mode (-1 or null for none), a list of roles otherwise. Run it inside a transaction when the caller wants all or nothing.
	*
	* @param list<int> $pContentIds
	* @param int|list<int>|null $pRoleValue
	* @return int  items given the access
	*/
	public function storeProtectionMany( array $pContentIds, $pRoleValue ): int {
		global $gBitSystem;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $pContentIds ), fn( $id ) => $id > 0 ) ) );
		$roles = array_values( array_unique( array_filter( array_map( 'intval', (array)$pRoleValue ), fn( $r ) => $r > 0 ) ) );
		if( $gBitSystem->isFeatureActive( 'protector_single_role' ) ) {
			$roles = array_slice( $roles, 0, 1 );
		}
		foreach( array_chunk( $ids, 500 ) as $block ) {
			$list = implode( ',', $block );
			$this->mDb->query( "DELETE FROM `".BIT_DB_PREFIX."liberty_content_role_map` WHERE `content_id` IN ( $list )" );
			foreach( $roles as $roleId ) {
				$this->mDb->query( "INSERT INTO `".BIT_DB_PREFIX."liberty_content_role_map` ( `role_id`, `content_id` ) SELECT $roleId, `content_id` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` IN ( $list )" );
			}
		}
		return count( $ids );
	}

	/**
	* Delete entry(ies) from liberty_content_role_map table with content_id.
	* 
	* @var object $pContent 
	*/
	public function expunge(): bool {
		if( \Bitweaver\BitBase::verifyId( $this->mContentId ) ) {
			$this->mDb->query( "DELETE FROM `".BIT_DB_PREFIX."liberty_content_role_map` WHERE `content_id`=?", [ $this->mContentId ] );
		}
		return true;
	}

	/**
	 * @param integer $ContentId 
	 * @return array liberty_content_role_map for selected content_id
	 * Ret -1 for anonymouse if alternatives are not stored
	**/
	public function getProtectionList( $ContentId = 0 ) {
		$ret = [];
		if( \Bitweaver\BitBase::verifyId( $ContentId ) ) {
			$ret = $this->mDb->GetAssoc( "SELECT `role_id`, `content_id` FROM `".BIT_DB_PREFIX."liberty_content_role_map` WHERE `content_id`=?", [ $ContentId ] );
		}
		return $ret;
	}
}

/**
* function to provide list of filtered content
**/
function protector_content_list() {
	global $gBitUser;
	$userId = $gBitUser->mUserId ?? 0;
	$roles = \array_keys($gBitUser->getRoles( $userId ?? 0, true )) ?: [-1];
	$ret = [
		'join_sql'  => " LEFT JOIN `" . BIT_DB_PREFIX . "liberty_content_role_map` lcrm ON ( lc.`content_id`=lcrm.`content_id` ) LEFT OUTER JOIN `" . BIT_DB_PREFIX . "users_roles_map` purm ON ( purm.`user_id` = " . $userId . " ) AND ( purm.`role_id`=lcrm.`role_id` ) ",
		'where_sql' => " AND (lcrm.`content_id` IS null OR lcrm.`role_id` IN(" . implode( ',', array_fill( 0, count( $roles ), '?' ) ) . " ) OR purm.`user_id` = ? ) ",
		'bind_vars' => [ ...$roles, $userId ],
	];
	return $ret;
}

/**
 * function to load a filtered content element
 * 
 * @param object $pContent 
 */
function protector_content_load( $pContent = null ) {
	global $gBitUser;
	$userId = $gBitUser->mUserId ?? -1;
	$roles = \array_keys($gBitUser->getRoles( $userId, true )) ?: [-1];
	protector_content_verify_access( $pContent, $roles );
	$ret = [
		'join_sql'  => " LEFT JOIN `" . BIT_DB_PREFIX . "liberty_content_role_map` lcrm ON ( lc.`content_id`=lcrm.`content_id` ) LEFT OUTER JOIN `" . BIT_DB_PREFIX . "users_roles_map` purm ON ( purm.`role_id`=lcrm.`role_id` ) ",
		'where_sql' => " AND (lcrm.`content_id` IS null OR lcrm.`role_id` IN(" . implode( ',', array_fill( 0, count( $roles ), '?' ) ) . " ) OR purm.`user_id`=?) ",
		'bind_vars' => [ $userId ],
	];
	$ret['bind_vars'] = [ ...$roles, ...$ret['bind_vars'] ];
	return $ret;
}

/**
* function to store a filtered content element
* 
* @param object $pObject
* @param array $pParamHash 
**/
function protector_content_store( $pObject, $pParamHash ) {
	global $gBitSystem, $gProtector;
	$errors = null;
	// If a content access system is active, let's call it
	if( $gBitSystem->isPackageActive( 'protector' ) ) {
		$before = array_keys( $gProtector->getProtectionList( $pParamHash['content_id'] ?? 0 ) );
		if( !$gProtector->storeProtection( $pParamHash ) ) {
			$errors['protector'] = $gProtector->mErrors['security'];
		} elseif( !empty( $pParamHash['protector']['apply_inside'] ) && method_exists( $pObject, 'getContainedContentIds' ) ) {
			// The box on the form: access is kept per item, so a container's own change reaches what is inside it only when asked. Done when the roles
			// actually changed; any container type can answer getContainedContentIds() (a fisheye gallery does).
			$after = array_keys( $gProtector->getProtectionList( $pParamHash['content_id'] ) );
			sort( $before );
			sort( $after );
			if( $before !== $after ) {
				$gProtector->storeProtectionMany( $pObject->getContainedContentIds(), $pParamHash['protector']['role_id'] ?? null );
			}
		}
	}
	return $errors;
}

/**
* function to store a filtered comment element
* 
* @param object $pContent
* @param array $pParamHash 
**/
function protector_comment_store( $pContent, $pParamHash ) {
	global $gBitSystem, $gProtector;
	$errors = null;
	// If a content access system is active, let's call it
	if( $gBitSystem->isPackageActive( 'protector' ) ) {
		if( isset( $pParamHash['comments_parent_id'] ) ) {
			$pParamHash['protector']['role_id'] = $pContent->mDb->GetOne( "SELECT `role_id` FROM `".BIT_DB_PREFIX."liberty_content_role_map` WHERE `content_id`=?", [ $pParamHash['comments_parent_id'] ] );
		}
		if( !$gProtector->storeProtection( $pParamHash ) ) {
			$errors['protector'] = $gProtector->mErrors['security'];
		}
	}
	return $errors;
}

/**
* function to delete a filtered content element
* 
* @param object $pContent
**/
function protector_content_expunge( $pContent = null ) {
		if( \Bitweaver\BitBase::verifyId( $pContent->mContentId ) ) {
			$pContent->mDb->query( "DELETE FROM `".BIT_DB_PREFIX."liberty_content_role_map` WHERE `content_id`=?", [ $pContent->mContentId ] );
		}
}

/**
* function to display a filtered content element
* 
* @param object $pContent
* @param array $pParamHash 
**/
function protector_content_display( &$pContent, &$pParamHash ) {
	global $gBitSystem, $gBitSmarty;
	$pContent->hasUserPermission( $pParamHash['perm_name'] ?? '' );
}

/**
* function to verify access to a filtered content element
* 
* @param object $pContent
* @param array $pHash 
**/
function protector_content_verify_access( $pContent, $pHash ) {
	global $gBitUser, $gBitSystem;

	// Called via invokeServices with no argument; derive roles from current user
	if( $pHash === null ) {
		$userId = $gBitUser->mUserId ?? -1;
		$pHash = \array_keys( $gBitUser->getRoles( $userId, true ) ) ?: [-1];
	}

	$error = null;
	if ( $pContent && $pContent->verifyId( $pContent->mContentId ) ) {
		$query = "SELECT lc.`content_id`, lcrm.`role_id` as `is_protected`
			FROM `".BIT_DB_PREFIX."liberty_content` lc
			LEFT JOIN `".BIT_DB_PREFIX."liberty_content_role_map` lcrm ON ( lc.`content_id`=lcrm.`content_id` ) LEFT OUTER JOIN `".BIT_DB_PREFIX."users_roles_map` urm ON ( urm.`user_id`=". ( $gBitUser->mUserId ?? 0 ) ." ) AND ( urm.`role_id`=lcrm.`role_id` )
			WHERE lc.`content_id` = ?";
		$ret = $pContent->mDb->getRow( $query, [ $pContent->mContentId ] );
		if( $ret and is_numeric($ret['is_protected']) and !\in_array( $ret['is_protected'], $pHash ?? [] ) ) {
			$gBitSystem->fatalPermission( 'protector permission fail' );
		} else {
			if ( $ret and is_numeric($ret['is_protected']) and $ret['is_protected'] == -1 )
				$pContent->mViewPublic = 'public';
		}
	}
	return $error;
}

/**
* function to edit a filtered content element
* 
* @param object $pContent
**/
function protector_content_edit( $pContent, $pFunctionParam ) {
	global $gProtector, $gBitUser, $gBitSmarty;
	$roles = $gBitUser->getRoles();
	$roles[-1]['role_name'] = "~~ System Default ~~";
	ksort( $roles );
	foreach( array_keys( $roles ) as $roleId ) {
		$protectorRolesId[$roleId] = $roleId != -1 ? $roles[$roleId]['role_name'] : "~~ System Default ~~";
	}
	if ( $pContent->mContentId ) {
		$serviceHash['protector']['role'] = $gProtector->getProtectionList( $pContent->mContentId );
	} else {
		if ( isset( $pContent->mInfo['parent_id'] ) ) {
			$serviceHash['protector']['role'] = $gProtector->getProtectionList( $pContent->mInfo['parent_id'] );
		}
	}
	if ( isset( $serviceHash['protector']['role'] ) ) { $prot = array_keys( $serviceHash['protector']['role'] ); }
	$serviceHash['protector']['role_id'] = empty( $prot[0] ) ? -1 : $prot[0];
	// how many items a container holds, for the "apply to everything inside" box (0 for anything that is not a container)
	$gBitSmarty->assign( 'protectorInsideCount', $pContent->mContentId && method_exists( $pContent, 'getContainedContentIds' ) ? count( $pContent->getContainedContentIds() ) : 0 );
	$gBitSmarty->assign( 'serviceHash', $serviceHash );
	$gBitSmarty->assign( 'protectorRolesId', $protectorRolesId );
	$gBitSmarty->assign( 'protectorRoles', $roles );
}
