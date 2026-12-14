<?php
declare(strict_types=1);

// Arranger settings. Environment variables override these values.
// Keep GitHub credentials in GITHUB_TOKEN; never put secrets in this file.
return array (
  'repository_url' => 'https://repo.packagist.org',
  'user_agent' => 'Arranger/dev-main (+https://github.com/feluqa/arranger)',
  'metadata_ttl' => 3600,
  'store_source_code' => false,
  'download_sub_dependencies' => false,
  'security_check' => true,
  'security_allow_unlisted' => false,
);
