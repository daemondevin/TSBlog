<?php
defined('TS_ROOT') or exit;
// The installed release. tools/build-release.php rewrites these three lines when it builds a package:
// the version, where to look for updates, and the public key that update packages must be signed with.

const TS_VERSION    = '1.4.0';
const TS_UPDATE_URL = 'https://github.com/daemondevin/TSBlog/releases/latest/download/latest.json';
const TS_UPDATE_KEY = 'lY/X7VlkAtGH5f+fQZ7pPVWPuSkbH9AbLzX3xzidJRY=';
