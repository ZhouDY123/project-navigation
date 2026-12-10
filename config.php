<?php
declare(strict_types=1);

const APP_NAME = '三奇.项目导航';
const INTERNAL_CATEGORY_ID = 'internal-admin';
$localDbPath = in_array(PHP_SAPI, ['cli', 'cli-server'], true) ? getenv('NAV_LOCAL_DB_PATH') : false;
define('DB_PATH', $localDbPath ?: (PHP_SAPI === 'cli-server'
    ? __DIR__ . '/.data/devhub.sqlite'
    : '/tmp/apc_project_navigation/devhub.sqlite'));
const ADMIN_USERNAME = 'admin';
const ADMIN_PASSWORD_HASH = '$2y$12$elE3PieGpcMn5g9pX0VHbuP.On3Xo0RiiReZ.c/0af.EGUxyY26su';
