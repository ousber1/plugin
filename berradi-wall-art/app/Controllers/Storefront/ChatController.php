<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\Chat\ChatException;
use App\Services\Chat\LiveChat;

/**
 * v2.7 live chat, visitor side (JSON): read new messages, send a message. Polled by the chat bubble.
 */
final class ChatController extends Controller
{
    public function state(): Response
    {
        $this->guard();
        $conv = LiveChat::current();
        $after = max(0, $this->request->int('after'));
        if ($conv !== null && $this->request->bool('open')) {
            LiveChat::readByVisitor((int) $conv['id']);
            $conv['unread_visitor'] = 0;
        }
        return $this->json($this->payload($conv, $after));
    }

    public function send(): Response
    {
        $this->guard();
        if ($this->request->str('website') !== '') {
            // honeypot filled by a robot: pretend it worked, store nothing
            return $this->json(['ok' => true] + $this->payload(null, 0));
        }
        try {
            $conv = LiveChat::visitorSays($this->request->str('message'), [
                'name' => $this->request->str('name'),
                'contact' => $this->request->str('contact'),
                'page' => $this->safePage($this->request->str('page')),
            ]);
        } catch (ChatException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        LiveChat::readByVisitor((int) $conv['id']);
        $conv['unread_visitor'] = 0;
        return $this->json($this->payload($conv, max(0, $this->request->int('after'))));
    }

    private function guard(): void
    {
        if (!LiveChat::enabled()) {
            throw new HttpException(404);
        }
    }

    /** Only a path of this site is kept as the starting page. */
    private function safePage(string $page): string
    {
        $path = (string) parse_url($page, PHP_URL_PATH);
        return str_starts_with($path, '/') && !str_starts_with($path, '//') ? mb_substr($path, 0, 255) : '';
    }

    /** @param array<string,mixed>|null $conv @return array<string,mixed> */
    private function payload(?array $conv, int $after): array
    {
        return [
            'ok' => true,
            'online' => LiveChat::staffOnline(),
            'started' => $conv !== null,
            'unread' => $conv !== null ? (int) $conv['unread_visitor'] : 0,
            'messages' => $conv !== null ? LiveChat::messages((int) $conv['id'], $after, 'visitor') : [],
        ];
    }
}
