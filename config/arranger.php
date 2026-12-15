<?php
declare(strict_types=1);

// Arranger settings. Environment variables override these values.
// repository_url accepts one base URL or an array of repository base URLs.
// Keep GitHub credentials in GITHUB_TOKEN; never put secrets in this file.
return array (
  'repository_url' => ['https://repo.packagist.org'],
  'user_agent' => 'Arranger (+https://github.com/feluqa/arranger)',
  'update_check_interval' => 43200,
  'metadata_ttl' => 3600,
  'max_archive_bytes' => 1073741824,
  'store_source_code' => false,
  'download_sub_dependencies' => false,
  'security_check' => true,
  'security_allow_unlisted' => false,
);
