<?php

namespace Framework\Http;

/**
 * Class Flash
 *
 * One-time messages for the user, typically shown after a redirect ("The post was saved."). The action stores the
 * message and redirects (POST -> redirect -> GET), the next page shows the message once and it disappears.
 *
 * In a controller:
 *
 *     $this->flash('success', 'The post was saved.');
 *     return $this->redirect($this->url('post.index'));
 *
 * In a view or layout (the variable $flash is available in all views):
 *
 *     <?php foreach ($flash->pull() as [$type, $message]) : ?>
 *         <div class="alert alert-<?= e($type) ?>"><?= e($message) ?></div>
 *     <?php endforeach ?>
 *
 * The messages are stored in the session until they are shown (pulled), so they are not lost if another request
 * (e.g. an AJAX request) comes in between.
 */
class Flash
{
    /**
     * Session key of the stored messages.
     */
    public const SESSION_KEY = 'fw.session.flash';

    private Session $session;

    /**
     * @param Session $session The session where the messages are stored.
     */
    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    /**
     * Adds a message to be shown on the next page.
     *
     * @param string $type Type of the message, e.g. 'success', 'danger', 'warning' or 'info' (Bootstrap alert classes).
     * @param string $message Text of the message (plain text, it is escaped when shown).
     * @return void
     */
    public function add(string $type, string $message): void
    {
        $messages = $this->session->get(self::SESSION_KEY, []);
        $messages[] = [$type, $message];
        $this->session->set(self::SESSION_KEY, $messages);
    }

    /**
     * Checks whether there are messages to be shown.
     *
     * @return bool True if there is at least one message.
     */
    public function has(): bool
    {
        return $this->session->get(self::SESSION_KEY, []) !== [];
    }

    /**
     * Returns all messages and removes them, so each message is shown only once.
     *
     * @return array<int, array{0: string, 1: string}> List of [type, message] pairs in the order they were added.
     */
    public function pull(): array
    {
        return $this->session->pull(self::SESSION_KEY, []);
    }
}
