<?php

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;
use Twig\Extension\CoreExtension;

// the kiosk has no per-user accounts, so locale and timezone are global settings, not a negotiation
class LocaleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Environment $twig,
        #[Autowire(env: 'STRICHLISTE_I18N_LANGUAGE')] private readonly string $language,
        #[Autowire(env: 'STRICHLISTE_I18N_TIMEZONE')] private readonly string $timezone,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // priority 20: ahead of Symfony's LocaleListener (16)
            KernelEvents::REQUEST => [['onKernelRequest', 20]],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if ('' !== $this->language) {
            $event->getRequest()->setLocale($this->language);
        }

        // display only: storage and the API stay in PHP's default timezone, which "auto" also shows
        if ('' !== $this->timezone && 'auto' !== $this->timezone) {
            $this->twig->getExtension(CoreExtension::class)->setTimezone($this->timezone);
        }
    }
}
