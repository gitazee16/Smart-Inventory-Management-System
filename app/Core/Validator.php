<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Validator input backend dengan aturan berbentuk string.
 * Contoh: 'required|min:3|max:40|unique:products,sku'.
 *
 * Aturan yang didukung:
 * required, nullable, string, integer, numeric, email, min:n, max:n, label:nama tampilan,
 * min_value:n, max_value:n, in:a,b,c, regex:/pola/, confirmed, date, exists:tabel,kolom,
 * unique:tabel,kolom,digits
 */
final class Validator
{
    /** @var array<string,mixed> */
    private array $data;

    /** @var array<string,string> */
    private array $rules;

    /** @var array<string,string> */
    private array $errors = [];

    /** @var array<string,mixed> */
    private array $validated = [];

    /** @var array<string,string> */
    private array $customMessages;

    private string $currentRule = '';

    /**
     * @param array<string,mixed> $data
     * @param array<string,string> $rules
     * @param array<string,string> $customMessages
     */
    public function __construct(array $data, array $rules, array $customMessages = [])
    {
        $this->data = $data;
        $this->rules = $rules;
        $this->customMessages = $customMessages;
        $this->run();
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,string> $rules
     * @param array<string,string> $messages
     */
    public static function make(array $data, array $rules, array $messages = []): self
    {
        return new self($data, $rules, $messages);
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules = explode('|', $ruleString);
            $value = $this->data[$field] ?? null;
            $isNullable = in_array('nullable', $rules, true);
            $isEmpty = $value === null || $value === '';

            if ($isEmpty && !in_array('required', $rules, true)) {
                if ($isNullable || $value === '') {
                    $this->validated[$field] = $isNullable ? null : '';
                }
                continue;
            }

            foreach ($rules as $rule) {
                if ($rule === 'nullable') {
                    continue;
                }

                $parts = explode(':', $rule, 2);
                $name = $parts[0];
                $arg = $parts[1] ?? null;

                if (!$this->applyRule($field, $name, $arg, $value, $rules)) {
                    break;
                }
            }

            if (!isset($this->errors[$field]) && !array_key_exists($field, $this->validated)) {
                $this->validated[$field] = $value;
            }
        }

        // Pastikan semua field yang lolos masuk ke validated.
        foreach (array_keys($this->rules) as $field) {
            if (!isset($this->errors[$field]) && !array_key_exists($field, $this->validated)) {
                $this->validated[$field] = $this->data[$field] ?? null;
            }
        }
    }

    private function applyRule(string $field, string $rule, ?string $arg, mixed $value, array $allRules): bool
    {
        $this->currentRule = $rule;
        $label = $this->label($field);

        // Aturan 'label:...' menimpa label field agar pesan sesuai konteks.
        foreach ($allRules as $candidate) {
            if (str_starts_with($candidate, 'label:')) {
                $label = substr($candidate, 6);
                break;
            }
        }

        switch ($rule) {
            case 'label':
                return true;

            case 'required':
                if ($value === null || (is_string($value) && trim($value) === '')) {
                    return $this->fail($field, "{$label} wajib diisi.");
                }
                return true;

            case 'string':
                if (!is_string($value)) {
                    return $this->fail($field, "{$label} harus berupa teks.");
                }
                return true;

            case 'integer':
                if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
                    return $this->fail($field, "{$label} harus berupa angka bulat.");
                }
                return true;

            case 'numeric':
                if (!is_numeric($value)) {
                    return $this->fail($field, "{$label} harus berupa angka.");
                }
                return true;

            case 'email':
                if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    return $this->fail($field, "Format {$label} tidak valid.");
                }
                return true;

            case 'min':
                if (!is_string($value) || mb_strlen($value) < (int) $arg) {
                    return $this->fail($field, "{$label} minimal " . (int) $arg . ' karakter.');
                }
                return true;

            case 'max':
                if (is_string($value) && mb_strlen($value) > (int) $arg) {
                    return $this->fail($field, "{$label} maksimal " . (int) $arg . ' karakter.');
                }
                return true;

            case 'min_value':
                if (!is_numeric($value) || (float) $value < (float) $arg) {
                    return $this->fail($field, "{$label} tidak boleh kurang dari " . (int) $arg . '.');
                }
                return true;

            case 'max_value':
                if (!is_numeric($value) || (float) $value > (float) $arg) {
                    return $this->fail($field, "{$label} tidak boleh lebih dari " . (int) $arg . '.');
                }
                return true;

            case 'in':
                $allowed = explode(',', (string) $arg);
                if (!in_array((string) $value, $allowed, true)) {
                    return $this->fail($field, "Pilihan {$label} tidak valid.");
                }
                return true;

            case 'regex':
                if (!is_string($value) || @preg_match($arg, $value) !== 1) {
                    return $this->fail($field, "Format {$label} tidak valid.");
                }
                return true;

            case 'confirmed':
                if ((string) $value !== (string) ($this->data[$field . '_confirmation'] ?? '')) {
                    return $this->fail($field, "Konfirmasi {$label} tidak sama.");
                }
                return true;

            case 'date':
                if (!is_string($value) || strtotime($value) === false) {
                    return $this->fail($field, "{$label} harus berupa tanggal yang valid.");
                }
                return true;

            case 'unique':
            case 'exists':
                [$table, $column] = array_pad(explode(',', (string) $arg), 2, 'id');
                $ignoreId = null;

                // dukung unique:tabel,kolom,ID yang diabaikan (untuk mode edit)
                $segments = explode(',', (string) $arg);
                if (count($segments) === 3) {
                    $ignoreId = (int) $segments[2];
                }

                $sql = "SELECT COUNT(*) FROM {$table} WHERE {$column} = :value";
                $params = ['value' => $value];

                if ($rule === 'unique' && $ignoreId !== null && $ignoreId > 0) {
                    $sql .= ' AND id <> :ignore_id';
                    $params['ignore_id'] = $ignoreId;
                }

                $stmt = Database::pdo()->prepare($sql);
                $stmt->execute($params);
                $count = (int) $stmt->fetchColumn();

                if ($rule === 'unique' && $count > 0) {
                    return $this->fail($field, "{$label} sudah digunakan.");
                }

                if ($rule === 'exists' && $count === 0) {
                    return $this->fail($field, "{$label} tidak valid.");
                }
                return true;

            case 'digits':
                if (!is_string($value) && !is_int($value)) {
                    return $this->fail($field, "{$label} harus berupa angka.");
                }
                if (!preg_match('/^\d+$/', (string) $value)) {
                    return $this->fail($field, "{$label} harus berupa angka.");
                }
                return true;

            default:
                throw new \RuntimeException('Aturan validasi tidak dikenal: ' . $rule);
        }
    }

    private function fail(string $field, string $message): bool
    {
        // Pesan kustom dapat khusus per aturan (mis. "password.confirmed"),
        // lalu fallback ke pesan per field, lalu pesan bawaan.
        $this->errors[$field] = $this->customMessages[$field . '.' . $this->currentRule]
            ?? $this->customMessages[$field]
            ?? $message;

        return false;
    }

    private function label(string $field): string
    {
        // Singkatan/nama field yang pesannya lebih jelas bila ditulis khusus.
        $labels = [
            'sku'              => 'SKU',
            'category_id'      => 'Kategori',
            'min_stock'        => 'Stok minimum',
            'opening_stock'    => 'Stok awal',
            'purchase_price'   => 'Harga beli',
            'selling_price'    => 'Harga jual',
            'storage_location' => 'Lokasi penyimpanan',
        ];

        return $labels[$field] ?? ucfirst(str_replace(['_', '.'], ' ', $field));
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * @return array<string,string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string,mixed>
     */
    public function validated(): array
    {
        return $this->validated;
    }
}
