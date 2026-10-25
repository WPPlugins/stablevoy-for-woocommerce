<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Gateway;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/** Registers the gateway with the block-based checkout. */
final class BlocksPaymentMethod extends AbstractPaymentMethodType
{
    protected $name = Gateway::ID;

    public function __construct(private readonly string $pluginFile)
    {
    }

    public function initialize(): void
    {
        $this->settings = (array) get_option('woocommerce_' . Gateway::ID . '_settings', []);
    }

    public function is_active(): bool
    {
        return ($this->settings['enabled'] ?? 'no') === 'yes';
    }

    /** @return list<string> */
    public function get_payment_method_script_handles(): array
    {
        wp_register_script(
            'stablevoy-blocks',
            plugins_url('assets/blocks.js', $this->pluginFile),
            ['wc-blocks-registry', 'wp-element', 'wp-html-entities'],
            (string) (get_file_data($this->pluginFile, ['Version' => 'Version'])['Version'] ?? ''),
            true,
        );
        return ['stablevoy-blocks'];
    }

    /** @return array<string, mixed> */
    public function get_payment_method_data(): array
    {
        return [
            'title' => (string) ($this->settings['title'] ?? ''),
            'description' => (string) ($this->settings['description'] ?? ''),
        ];
    }
}
