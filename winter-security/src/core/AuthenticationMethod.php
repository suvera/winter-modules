<?php
declare(strict_types=1);

namespace dev\winterframework\security\core;

/** How a principal was authenticated. */
enum AuthenticationMethod: string {
    case JWT = 'jwt';
    case INTROSPECTION = 'introspection';
    case API_KEY = 'apikey';
    case SESSION = 'session';
    case SAML = 'saml';
    case WEBAUTHN = 'webauthn';
    case WS_TICKET = 'ws-ticket';
    case RUN_AS = 'run-as';
}
