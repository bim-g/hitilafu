<?php

/**
 * Live demo for the documentation site.
 *
 * docs/build.sh serves this file with PHP's built-in web server and saves the
 * error page it produces as demo.html, so the site always shows the page of
 * the current version of Hitilafu. It is not part of the published site.
 */

use Wepesi\Hitilafu\Hitilafu;

require __DIR__ . '/../../vendor/autoload.php';

ini_set('display_errors', '0');

Hitilafu::register()
    ->setAppName('Duka shop')
    ->setTheme('dark')
    ->setBasePath(dirname(__DIR__, 2))
    ->addSolution(
        'payment gateway',
        'Check the payment gateway settings',
        'The gateway did not answer in time. Make sure PAYMENT_GATEWAY_URL points to the right environment and that the server can reach it.',
        [['text' => 'Payment gateway status page', 'url' => 'https://example.com/status']]
    );

final class PaymentGateway
{
    public function charge(string $orderId, int $amountInCents): void
    {
        try {
            $this->send('/charges', ['order' => $orderId, 'amount' => $amountInCents]);
        } catch (RuntimeException $e) {
            throw new RuntimeException("Payment gateway timeout while charging order {$orderId}", 504, $e);
        }
    }

    private function send(string $path, array $payload): void
    {
        throw new RuntimeException("Connection to https://pay.example.com{$path} timed out after 30 seconds");
    }
}

final class CheckoutController
{
    public function __construct(private PaymentGateway $gateway)
    {
    }

    public function confirm(string $orderId): void
    {
        $this->gateway->charge($orderId, 12900);
    }
}

$_SERVER['REQUEST_URI'] = '/checkout/confirm?order=A-1042';
$_GET = ['order' => 'A-1042'];

(new CheckoutController(new PaymentGateway()))->confirm('A-1042');
