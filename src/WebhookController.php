<?php
declare(strict_types=1);

namespace Pereval\Symfony;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class WebhookController
{
    private WebhookDecoderInterface $decoder;
    private WebhookSinkInterface $sink;

    public function __construct(WebhookDecoderInterface $decoder, WebhookSinkInterface $sink)
    {
        $this->decoder = $decoder;
        $this->sink = $sink;
    }

    public function __invoke(Request $request): Response
    {
        if ($request->getRealMethod() !== 'POST') {
            return new Response('', 405, ['Allow' => 'POST']);
        }
        $signatures = $request->headers->all('X-Network-Signature');
        if (count($signatures) !== 1 || $signatures[0] === '') {
            return new Response('', 401);
        }
        try {
            $event = $this->decoder->decode($request->getContent(), $signatures[0]);
        } catch (InvalidSignature $e) {
            return new Response('', 401);
        } catch (\UnexpectedValueException $e) {
            return new Response('', 400);
        }

        // A failed handler or queue write must never be acknowledged.
        $this->sink->deliver($event);
        return new Response('', 204);
    }
}
