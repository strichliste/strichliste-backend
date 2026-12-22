<?php

namespace App\EventSubscriber;

use App\Service\SettingsService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;
use Twig\Extension\CoreExtension;

// the kiosk has no per-user accounts, so locale and timezone are global settings (i18n.*), not a negotiation
class LocaleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly Environment $twig,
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
        $locale = (string) $this->settings->getOrDefault('i18n.language', 'en');
        if ('' !== $locale) {
            $event->getRequest()->setLocale($locale);
        }

        // display only: storage and the API stay in PHP's default timezone, which "auto" also shows
        $timezone = (string) $this->settings->getOrDefault('i18n.timezone', 'auto');
        if ('' !== $timezone && 'auto' !== $timezone) {
            $this->twig->getExtension(CoreExtension::class)->setTimezone($timezone);
        }
    }
}
