<?php

namespace Tnt\Account\TwoFactor;

use dry\email\Channel;
use dry\email\Email;
use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;
use Tnt\Account\Contracts\User\TwoFactorInterface;

/**
 * Mails the verification code right away through dry's email module.
 *
 * The mail goes through the regular dispatcher, so the channel recipients and
 * the BCC it adds in production receive a copy like with every other mail.
 */
class EmailCodeMailer implements TwoFactorCodeMailerInterface
{
    /**
     * @var TwoFactorConfig
     */
    private $config;

    /**
     * @param TwoFactorConfig $config
     */
    public function __construct(TwoFactorConfig $config)
    {
        $this->config = $config;
    }

    /**
     * {@inheritdoc}
     */
    public function send(TwoFactorInterface $user, string $code): void
    {
        // Always true on dry3, but old dry is not a dependency of the 2.x line.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!method_exists(Email::class, 'send_now')) {
            throw new TwoFactorMailException(
                'Two factor authentication needs \dry\email\Email::send_now(). ' .
                    'Update dry: on old dry that is commit 96ed8b9a of 2026-05-11 or newer, ' .
                    'on dry3 v3.9.0-beta.38 or newer.'
            );
        }

        $address = $user->getTwoFactorEmail();

        if ($address === null || $address === '') {
            throw new TwoFactorMailException(
                'The user has no address to mail the verification code to.'
            );
        }

        $email = new Email();
        $email->subject = $this->config->getSubject($code);
        $email->recipients = [$address];
        $email->body = $this->renderBody($user, $code);
        // Lets mail clients and browsers offer the code for autofill. Set
        // through __set() because dry's Email declares no @property for it.
        $email->__set('headers', ['One-Time-Code' => $code]);

        $email->send_now($this->channel());
    }

    /**
     * Load the channel (dry creates it when it does not exist yet). A channel
     * that was never configured gets the same placeholder values the dry admin
     * uses for its dry-2fa-code channel. Edit the channel in the admin to set
     * the sender of the code mail.
     *
     * @return Channel
     */
    private function channel(): Channel
    {
        $channel = Channel::get($this->config->getChannel());

        if (!$channel->isConfigured()) {
            $channel->from_name = 'Drie CMS';
            $channel->from_email = 'no-reply@tnt.be';
            $channel->recipients = ['junk@tnt.be'];
            $channel->save();
        }

        return $channel;
    }

    /**
     * Render the mail body: the project template when accounts.two_factor.template
     * is set, the package default otherwise.
     *
     * @param TwoFactorInterface $user
     * @param string $code
     * @return string
     */
    private function renderBody(TwoFactorInterface $user, string $code): string
    {
        $variables = [
            'code' => $code,
            'user' => $user,
            'email' => $user->getTwoFactorEmail(),
            'ttl_minutes' => (int) ceil($this->config->getCodeTtl() / 60),
        ];

        $template = $this->config->getTemplate();

        if ($template === null) {
            return $this->renderDefault($variables);
        }

        // The same template engine PendingEmail (Mail::template()) uses, so
        // the path is relative to app/templates like the project's other mails.
        $tpl = new \dry\Template();

        // dry's Template takes its variables through __set().
        foreach ($variables as $name => $value) {
            $tpl->__set($name, $value);
        }

        return $tpl->get($template);
    }

    /**
     * Render the plain PHP template shipped with the package.
     *
     * @param array<string, mixed> $variables
     * @return string
     */
    private function renderDefault(array $variables): string
    {
        $render = static function (string $__file, array $__variables): string {
            extract($__variables, EXTR_SKIP);
            ob_start();

            try {
                include $__file;
            } catch (\Throwable $exception) {
                ob_end_clean();
                throw $exception;
            }

            return (string) ob_get_clean();
        };

        return $render(
            __DIR__ . '/../../templates/two-factor-code.php',
            $variables
        );
    }
}
