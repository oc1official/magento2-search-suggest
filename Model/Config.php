<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const PREFIX = 'furman_search_suggest/';
    private const DEFAULT_IMAGE_ID = 'cart_page_product_thumbnail';
    private const DEFAULT_INPUT_SELECTOR = 'form.minisearch input[name="q"], #search';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->flag('general/enabled', false, $storeId);
    }

    public function showImage(?int $storeId = null): bool
    {
        return $this->flag('display/show_image', true, $storeId);
    }

    public function showPrice(?int $storeId = null): bool
    {
        return $this->flag('display/show_price', true, $storeId);
    }

    /** Only the exact 'everyone' opens access to guests; missing, empty or unknown means logged_in (fail closed). */
    public function getAudience(?int $storeId = null): string
    {
        return $this->read('general/audience', $storeId) === 'everyone' ? 'everyone' : 'logged_in';
    }

    public function getLimit(?int $storeId = null): int
    {
        return $this->int('general/limit', 6, 1, 12, $storeId);
    }

    public function getMinLength(?int $storeId = null): int
    {
        return $this->int('general/min_length', 2, 1, 5, $storeId);
    }

    public function getDelay(?int $storeId = null): int
    {
        return $this->int('general/delay', 180, 50, 1000, $storeId);
    }

    public function getCacheTtl(?int $storeId = null): int
    {
        return $this->int('cache/ttl', 600, 0, 86400, $storeId);
    }

    public function getCacheMaxLength(?int $storeId = null): int
    {
        return $this->int('cache/max_length', 20, 0, 64, $storeId);
    }

    /** An unknown stock mode gives `demote`. */
    public function getStockMode(?int $storeId = null): string
    {
        $value = $this->read('general/out_of_stock', $storeId);
        return in_array($value, ['demote', 'hide', 'normal'], true) ? $value : 'demote';
    }

    public function getImageId(?int $storeId = null): string
    {
        return $this->text('display/image_id', self::DEFAULT_IMAGE_ID, $storeId);
    }

    public function getInputSelector(?int $storeId = null): string
    {
        return $this->text('display/input_selector', self::DEFAULT_INPUT_SELECTOR, $storeId);
    }

    public function getAccentColor(?int $storeId = null): string
    {
        return $this->color('style/accent_color', $storeId);
    }

    public function getButtonBackground(?int $storeId = null): string
    {
        return $this->color('style/button_background', $storeId);
    }

    public function getButtonTextColor(?int $storeId = null): string
    {
        return $this->color('style/button_text', $storeId);
    }

    private function read(string $field, ?int $storeId): ?string
    {
        $value = $this->scopeConfig->getValue(
            self::PREFIX . $field,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return is_scalar($value) ? (string) $value : null;
    }

    /** A missing value gives the default; only '1' is true. */
    private function flag(string $field, bool $default, ?int $storeId): bool
    {
        $value = $this->read($field, $storeId);
        return $value === null ? $default : $value === '1';
    }

    /** Null, empty or non-numeric gives the default; numbers outside the range are clamped. */
    private function int(string $field, int $default, int $min, int $max, ?int $storeId): int
    {
        $text = trim((string) $this->read($field, $storeId));
        if (preg_match('/^[+-]?\d+$/', $text) !== 1) {
            return $default;
        }

        $negative = str_starts_with($text, '-');
        $digits = ltrim(ltrim($text, '+-'), '0');
        if (strlen($digits) > 18) {
            // Beyond the PHP int range: clamp to the limit.
            $number = $negative ? PHP_INT_MIN : PHP_INT_MAX;
        } else {
            $number = $digits === '' ? 0 : (int) $digits;
            $number = $negative ? -$number : $number;
        }

        return max($min, min($max, $number));
    }

    /** The value ends up in CSS: anything that is not #RRGGBB becomes ''. */
    private function color(string $field, ?int $storeId): string
    {
        $value = trim((string) $this->read($field, $storeId));
        return preg_match('/^#[0-9a-f]{6}$/iD', $value) === 1 ? strtolower($value) : '';
    }

    private function text(string $field, string $default, ?int $storeId): string
    {
        $value = trim((string) $this->read($field, $storeId));
        return $value === '' ? $default : $value;
    }
}
