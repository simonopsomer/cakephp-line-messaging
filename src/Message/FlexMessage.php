<?php
declare(strict_types=1);

namespace LineMessaging\Message;

use Cake\Core\Configure;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Cake\View\Exception\MissingTemplateException;
use Cake\View\View;
use Cake\View\ViewBuilder;
use LineMessaging\Builder\FlexBuilder;
use LineMessaging\Client\LineApiClient;
use LineMessaging\Client\LineClientInterface;
use LineMessaging\Queue\MessageQueue;

/**
 * A Flex Message for one recipient, sent immediately or queued for batch delivery.
 *
 * The content comes from either:
 *  - a template in `templates/linemessage/` (in your app or a plugin) that echoes Flex JSON, or
 *  - setContents(), with an array or a FlexBuilder (handy for message classes, see the README).
 */
class FlexMessage
{
    protected ?string $altText = null;

    protected string $template = 'default';

    /**
     * @var array<string, mixed>
     */
    protected array $data = [];

    protected ?string $locale = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $contents = null;

    /**
     * @param string $to LINE user, group or room id.
     * @param \LineMessaging\Client\LineClientInterface|null $client Defaults to a client built from configuration.
     */
    public function __construct(protected string $to, protected ?LineClientInterface $client = null)
    {
    }

    public function setAltText(string $altText): static
    {
        $this->altText = $altText;

        return $this;
    }

    /**
     * Template name below `templates/linemessage/`. Use `Plugin.name` to pick a plugin's template.
     * Names without a plugin fall back to this plugin's built-in templates (`default`, `default_error`).
     */
    public function setTemplate(string $template): static
    {
        $this->template = $template;

        return $this;
    }

    /**
     * Locale used while the template renders (restored afterwards).
     */
    public function setLocale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    /**
     * Variables available in the template.
     *
     * @param array<string, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Use ready-made Flex contents instead of a template.
     *
     * @param array<string, mixed>|\LineMessaging\Builder\FlexBuilder $contents
     */
    public function setContents(array|FlexBuilder $contents): static
    {
        $this->contents = $contents instanceof FlexBuilder ? $contents->build() : $contents;

        return $this;
    }

    /**
     * The Flex contents (bubble or carousel). Empty array when nothing usable was produced.
     *
     * @return array<string, mixed>
     */
    public function render(): array
    {
        if ($this->contents !== null) {
            return $this->contents;
        }

        $oldLocale = I18n::getLocale();
        try {
            if ($this->locale !== null && $this->locale !== '') {
                I18n::setLocale($this->locale);
            }
            $json = $this->renderTemplate();
        } finally {
            I18n::setLocale($oldLocale);
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            Log::error(sprintf('LINE flex template "%s" did not output valid JSON: %s', $this->template, json_last_error_msg()));

            return [];
        }

        return $decoded;
    }

    /**
     * Send right away. Carousels above 12 bubbles are split over several pushes.
     *
     * @return bool True only when every push succeeded.
     */
    public function send(): bool
    {
        $payloads = FlexPayload::chunk($this->render());
        if ($payloads === []) {
            Log::error('Cannot send an empty LINE Flex message.');

            return false;
        }

        $altText = $this->resolveAltText();
        $ok = true;
        foreach ($payloads as $payload) {
            $message = ['type' => 'flex', 'altText' => $altText, 'contents' => $payload];
            $ok = $this->client()->push($this->to, [$message]) && $ok;
        }

        return $ok;
    }

    /**
     * Store the message; queued messages for the same recipient are delivered together as a carousel,
     * which saves push quota. See MessageQueue.
     */
    public function queue(): bool
    {
        return (new MessageQueue($this->client))->enqueue($this->to, $this->resolveAltText(), $this->render());
    }

    public function sendTextMessage(string $message): bool
    {
        return $this->client()->push($this->to, [['type' => 'text', 'text' => $message]]);
    }

    /**
     * Quote tokens are only supported on text messages.
     */
    public function sendQuotedTextMessage(string $quoteToken, string $message): bool
    {
        return $this->client()->push($this->to, [['type' => 'text', 'text' => $message, 'quoteToken' => $quoteToken]]);
    }

    protected function resolveAltText(): string
    {
        return FlexPayload::altText($this->altText, (string)Configure::read('LineMessaging.defaultAltText', 'Notification'));
    }

    protected function client(): LineClientInterface
    {
        return $this->client ??= LineApiClient::fromConfig();
    }

    protected function renderTemplate(): string
    {
        try {
            return $this->view()->render($this->template);
        } catch (MissingTemplateException $e) {
            if (str_contains($this->template, '.')) {
                throw $e;
            }

            // Not in the app: fall back to the plugin's built-in template of that name.
            return $this->view()->render('LineMessaging.' . $this->template);
        }
    }

    protected function view(): View
    {
        return (new ViewBuilder())
            ->setClassName(View::class)
            ->setTemplatePath('linemessage')
            ->setHelpers(['LineMessaging.Line'])
            ->setVars($this->data)
            ->disableAutoLayout()
            ->build();
    }
}
