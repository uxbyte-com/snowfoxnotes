<?php

declare(strict_types=1);

/*
 * Cross-origin requests only where AI apps and their tools (such as the MCP
 * Inspector in a browser) talk to the app: the MCP endpoint and the public
 * parts of OAuth. They work with keys in the Authorization header, never with
 * cookies – so any origin may ask, but no credentials travel along.
 */
return [
    'paths' => ['mcp', 'oauth/register', 'oauth/token', '.well-known/*'],
    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['WWW-Authenticate'],
    'max_age' => 600,
    'supports_credentials' => false,
];
