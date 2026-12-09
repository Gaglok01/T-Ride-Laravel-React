<?php

/*
 * RBAC isolated migration bootstrap.
 * Production migrations remain unchanged.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

putenv('TRIDE_RBAC_MIGRATION_PATH=' . __DIR__ . '/RbacMigrations');
$_ENV['TRIDE_RBAC_MIGRATION_PATH'] = __DIR__ . '/RbacMigrations';
$_SERVER['TRIDE_RBAC_MIGRATION_PATH'] = __DIR__ . '/RbacMigrations';
