<?php

namespace App\Http\Middleware;

use App\Support\AdminAudit;
use App\Support\ApiClients;
use Closure;
use Illuminate\Http\Request;

/**
 * API clients of other PCG systems (docs/API.md): bearer token, scope, optional
 * address allowlist. Every call is written to the audit log as "api: <client>".
 * Usage: ->middleware('api.client:personnel.read')
 */
class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next, string $scope)
    {
        $request->headers->set('Accept', 'application/json'); // errors as JSON too
        $client = ApiClients::forToken($request->bearerToken());
        if (!$client) {
            // audited without the token itself (only whether one was sent); the api limiter caps the volume
            AdminAudit::record('api.refused', $request->path(), ['reason' => 'token', 'token_sent' => $request->bearerToken() !== null], 401, 'api: unknown');

            return response()->json(['error' => 'invalid_token', 'message' => 'Missing, unknown, expired or revoked API token.'], 401)
                ->header('WWW-Authenticate', 'Bearer');
        }

        $actor = 'api: ' . $client->name;
        if (!ApiClients::ipAllowed($client, $request->ip())) {
            AdminAudit::record('api.refused', $request->path(), ['client_id' => $client->id, 'reason' => 'ip'], 403, $actor);

            return response()->json(['error' => 'address_not_allowed', 'message' => 'This token is not allowed from this address.'], 403);
        }
        if (!in_array($scope, $client->scope_list, true)) {
            AdminAudit::record('api.refused', $request->path(), ['client_id' => $client->id, 'reason' => 'scope', 'scope' => $scope], 403, $actor);

            return response()->json(['error' => 'insufficient_scope', 'message' => 'This token does not have the ' . $scope . ' scope.'], 403);
        }

        $request->attributes->set('api_client', $client);
        ApiClients::touch($client);

        $response = $next($request);
        AdminAudit::record($request->isMethod('GET') ? 'api.read' : 'api.write', $request->path(), ['client_id' => $client->id, 'scope' => $scope,
            'query' => array_keys($request->query())], $response->getStatusCode(), $actor);

        return $response->header('Cache-Control', 'no-store');
    }
}
