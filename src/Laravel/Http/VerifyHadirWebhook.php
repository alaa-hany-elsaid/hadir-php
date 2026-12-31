<?php

declare(strict_types=1);

namespace HadirChat\Laravel\Http;

use Closure;
use HadirChat\HadirException;
use HadirChat\Webhook;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks a Hadir callback or event (X-Hadir-Timestamp, X-Hadir-Signature) against
 * `hadir.webhook_secret` before your controller runs. A bad or old signature is
 * answered 401 (a body that is not JSON, 400) and never reaches it; a good one puts the parsed event on the request:
 *
 *     $event = $request->attributes->get('hadir_event');
 */
final class VerifyHadirWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('hadir.webhook_secret');
        if ($secret === '') {
            return response()->json(['error' => 'webhook_secret_missing'], 500);
        }
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                $request->header('X-Hadir-Timestamp'),
                $request->header('X-Hadir-Signature'),
                $secret,
            );
        } catch (HadirException $e) {
            return response()->json(['error' => $e->errorCode], $e->status === 400 ? 400 : 401);
        }
        $request->attributes->set('hadir_event', $event);

        return $next($request);
    }
}
