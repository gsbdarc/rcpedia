<?php
declare(strict_types=1);
return [
    // Deployment URL and registered SAML entity ID. No trailing slash.
    'base_url' => 'https://rcpedia-dev.stanford.edu/wrapped',
    'entity_id' => 'https://rcpedia-dev.stanford.edu/wrapped',
    // Empty means ANY identity authenticated by the configured Stanford IdP.
    // Required workgroup membership; must also be released through SPDB.
    'required_workgroup' => 'gsb-rc:linux',
    'idp_entity_id' => 'https://idp.stanford.edu/',
    'idp_sso_url' => 'https://login.stanford.edu/idp/profile/SAML2/Redirect/SSO',
    // Obtain and verify current signing certificate(s) from Stanford's IdP docs.
    'idp_cert_files' => [__DIR__ . '/certs/stanford-idp.crt'],
    'sp_cert_file' => __DIR__ . '/certs/sp.crt',
    'sp_key_file' => __DIR__ . '/certs/sp.key',
    'session_dir' => __DIR__ . '/sessions',
    'session_seconds' => 900,
    // SUNet IDs shown their released workgroups on the access-denied page.
    'debug_uids' => [],
    // SUNet IDs let in without the workgroup, for a report made for them anyway
    // (yen-wrapped [portal] extra_pages). Keep it short.
    'allowed_uids' => [],
];
