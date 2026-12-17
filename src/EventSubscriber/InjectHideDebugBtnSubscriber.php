<?php
// Suscriptor Symfony que inyecta CSS para ocultar el botón "Activar modo depuración" en todas las respuestas HTML (incluida la pantalla de error del BackOffice).

declare(strict_types=1);

namespace Modules\DebugNotices\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class InjectHideDebugBtnSubscriber implements EventSubscriberInterface
{
    // Declara que escucha kernel.response con prioridad muy baja para ejecutar tras otros listeners.
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -1000],
        ];
    }

    // Inyecta <style> antes de </head> en cualquier respuesta HTML. Registra traza en var/logs para depurar.
    public function onKernelResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        $request = $event->getRequest();

        @file_put_contents(
            _PS_ROOT_DIR_ . '/var/logs/modules_debug_notices.log',
            date('Y-m-d H:i:s') . ' path=' . $request->getPathInfo() . ' ct=' . (string) $response->headers->get('Content-Type') . "\n",
            FILE_APPEND
        );

        $content = $response->getContent();
        if (!is_string($content) || $content === '') {
            return;
        }
        if (stripos($content, '</head>') === false) {
            return;
        }

        $style = '<style>form[action*="/errors/enable-debug-mode"]{display:none !important;}a[href*="debug-mode"]{display:none !important;}</style>';
        $response->setContent(str_ireplace('</head>', $style . '</head>', $content));
    }
}
