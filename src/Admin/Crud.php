<?php
declare(strict_types=1);

namespace App\Admin;

use App\Core\DB;

/** Generic list / create / edit / delete controller driven by Resources::all(). */
final class Crud
{
    private const PER_PAGE = 25;
    private const BLOCK_TYPES = ['text', 'code', 'tip', 'warning', 'image', 'video', 'link'];

    public function __construct(private string $key, private array $r)
    {
    }

    public function handle(string $a): void
    {
        match ($a) {
            'new', 'edit' => $this->form(),
            'save' => $this->save(),
            'delete' => $this->delete(),
            default => $this->index(),
        };
    }

    private function table(): string
    {
        return $this->r['table'];
    }

    /* ------------------------------------------------------------------ list */

    private function index(): void
    {
        $where = ['1=1'];
        $params = [];
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '' && !empty($this->r['search'])) {
            $or = [];
            foreach ($this->r['search'] as $col) {
                $or[] = "t.`$col` LIKE ?";
                $params[] = '%' . $q . '%';
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        $filters = [];
        foreach ($this->r['filters'] ?? [] as $f) {
            $val = $_GET['f_' . $f] ?? '';
            if ($val !== '' && is_string($val)) {
                $where[] = "t.`$f` = ?";
                $params[] = $val;
                $filters[$f] = $val;
            }
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) DB::val('SELECT COUNT(*) FROM `' . $this->table() . "` t WHERE $whereSql", $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, (int) ($_GET['page'] ?? 1)));
        $rows = DB::all(
            'SELECT t.* FROM `' . $this->table() . "` t WHERE $whereSql ORDER BY " . $this->r['order'] . ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $params
        );

        // resolve relation labels + filter option lists
        $labels = [];
        foreach ($this->r['fields'] as $name => $f) {
            if ($f['type'] === 'relation' && (in_array($name, $this->r['list'], true) || in_array($name, $this->r['filters'] ?? [], true))) {
                $labels[$name] = $this->relationOptions($f);
            }
        }
        App::view('crud_list', [
            'title' => $this->r['title'], 'key' => $this->key, 'r' => $this->r, 'rows' => $rows, 'total' => $total,
            'page' => $page, 'pages' => $pages, 'q' => $q, 'filters' => $filters, 'labels' => $labels,
            'page_key' => $this->key,
        ]);
    }

    private function relationOptions(array $f): array
    {
        $rows = DB::all('SELECT x.id, (' . $f['label_sql'] . ') AS lbl FROM `' . $f['table'] . '` x ORDER BY x.id DESC LIMIT 1000');
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = (string) $row['lbl'];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ form */

    private function form(?array $posted = null, array $errors = []): void
    {
        $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        $row = $id ? DB::row('SELECT * FROM `' . $this->table() . '` WHERE id = ?', [$id]) : null;
        if ($id && !$row) {
            App::flash('err', 'رکورد پیدا نشد.');
            App::redirect(App::url($this->key));
        }
        $values = [];
        foreach ($this->r['fields'] as $name => $f) {
            if ($posted !== null) {
                $values[$name] = $posted[$name] ?? '';
                continue;
            }
            if ($row) {
                $raw = $row[$name];
                $values[$name] = match ($f['type']) {
                    'lines' => $raw ? implode("\n", (array) json_decode((string) $raw, true)) : '',
                    default => $raw ?? '',
                };
            } else {
                $values[$name] = $_GET[$name] ?? $f['default'] ?? '';
            }
        }
        $options = [];
        foreach ($this->r['fields'] as $name => $f) {
            if ($f['type'] === 'relation') {
                $options[$name] = $this->relationOptions($f);
            }
        }
        App::view('crud_form', [
            'title' => ($id ? 'ویرایش ' : 'افزودن ') . $this->r['singular'], 'key' => $this->key, 'r' => $this->r, 'id' => $id,
            'values' => $values, 'options' => $options, 'errors' => $errors, 'back' => $this->backUrl(),
        ]);
    }

    private function backUrl(): string
    {
        $b = (string) ($_GET['back'] ?? $_POST['back'] ?? '');
        return preg_match('/^index\.php\?p=[a-z_]+(&[a-zA-Z0-9_%=.\-]*)?$/', $b) ? $b : App::url($this->key);
    }

    /* ------------------------------------------------------------------ save */

    private function save(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $data = [];
        $errors = [];
        foreach ($this->r['fields'] as $name => $f) {
            $raw = $_POST[$name] ?? '';
            $raw = is_string($raw) ? str_replace("\r\n", "\n", $raw) : '';
            [$val, $err] = $this->cast($name, $f, $raw, $id);
            if ($err) {
                $errors[] = $f['label'] . ': ' . $err;
            }
            $data[$name] = $val;
        }
        if ($this->key==='paths' && !App::isAdmin()) {
            $old=$id?DB::row('SELECT price,is_free FROM paths WHERE id=?',[$id]):['price'=>0,'is_free'=>1];
            if (!$old || (int)$data['price']!==(int)$old['price'] || (int)$data['is_free']!==(int)$old['is_free']) $errors[]='تغییر قیمت یا دسترسی پولی فقط برای مدیر مجاز است.';
        }
        if (!$errors && isset($this->r['validate'])) {
            $errors = array_merge($errors, ($this->r['validate'])($data));
        }
        if ($errors) {
            $this->form($_POST, $errors);
            return;
        }
        if ($id) {
            DB::update($this->table(), $data, 'id = ?', [$id]);
            App::audit('update', $this->key, $id);
            App::flash('ok', 'تغییرات ذخیره شد.');
        } else {
            $id = DB::insert($this->table(), $data);
            App::audit('create', $this->key, $id);
            App::flash('ok', $this->r['singular'] . ' جدید ساخته شد.');
        }
        App::redirect($this->backUrl());
    }

    /** @return array{0:mixed,1:?string} [value, error] */
    private function cast(string $name, array $f, string $raw, int $id): array
    {
        $type = $f['type'];
        $required = !empty($f['required']);
        $raw = $type === 'blocks' || $type === 'textarea' ? $raw : trim($raw);

        switch ($type) {
            case 'text':
            case 'textarea':
            case 'url':
                $v = trim($raw);
                if ($v === '' && $required) {
                    return [null, 'الزامی است'];
                }
                if (mb_strlen($v) > ($f['max'] ?? 1000)) {
                    return [null, 'بیش از حد مجاز طولانی است'];
                }
                if ($v !== '' && isset($f['pattern']) && !preg_match($f['pattern'], $v)) {
                    return [null, 'قالب نامعتبر است'];
                }
                if ($type === 'url' && $v !== '' && !preg_match('~^https?://[^\s]+$~i', $v)) {
                    return [null, 'باید با http:// یا https:// شروع شود'];
                }
                if (!empty($f['unique']) && $v !== '' && DB::val('SELECT 1 FROM `' . $this->table() . "` WHERE `$name` = ? AND id <> ?", [$v, $id])) {
                    return [null, 'تکراری است'];
                }
                return [$v, null];
            case 'int':
                if ($raw === '') {
                    return [$f['default'] ?? 0, null];
                }
                if (!preg_match('/^-?\d+$/', en_num($raw))) {
                    return [null, 'باید عدد صحیح باشد'];
                }
                $n = (int) en_num($raw);
                if ($n < ($f['min'] ?? PHP_INT_MIN) || $n > ($f['max'] ?? PHP_INT_MAX)) {
                    return [null, 'خارج از بازهٔ مجاز (' . ($f['min'] ?? '') . ' تا ' . ($f['max'] ?? '') . ')'];
                }
                return [$n, null];
            case 'datetime':
                $v = trim(str_replace('T', ' ', $raw));
                if ($v === '') {
                    return $required ? [null, 'الزامی است'] : [null, null];
                }
                $v = en_num($v);
                if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $v) || strtotime($v) === false) {
                    return [null, 'قالب تاریخ باید مثل 2026-12-31 18:30 باشد (میلادی، به وقت سرور)'];
                }
                return [date('Y-m-d H:i:s', (int) strtotime($v)), null];
            case 'bool':
                return [$raw === '1' ? 1 : 0, null];
            case 'select':
                if (!array_key_exists($raw, $f['options']) && !array_key_exists((string) (int) $raw, $f['options'])) {
                    return [null, 'گزینهٔ نامعتبر'];
                }
                return [$raw, null];
            case 'relation':
                if ($raw === '' || $raw === '0') {
                    return !empty($f['nullable']) ? [null, null] : [null, 'الزامی است'];
                }
                if (!ctype_digit($raw) || !DB::val('SELECT 1 FROM `' . $f['table'] . '` WHERE id = ?', [(int) $raw])) {
                    return [null, 'مقدار انتخاب‌شده وجود ندارد'];
                }
                return [(int) $raw, null];
            case 'lines':
                $lines = array_values(array_filter(array_map('trim', explode("\n", $raw)), 'strlen'));
                if ($required && !$lines) {
                    return [null, 'الزامی است'];
                }
                foreach ($lines as $l) {
                    if (mb_strlen($l) > 500) {
                        return [null, 'هر خط حداکثر ۵۰۰ نویسه'];
                    }
                }
                return [$lines ? json_enc($lines) : null, null];
            case 'blocks':
                return $this->castBlocks($raw);
        }
        return [null, 'نوع فیلد ناشناخته'];
    }

    private function castBlocks(string $raw): array
    {
        if (trim($raw) === '') {
            return [json_enc([]), null];
        }
        $in = json_decode($raw, true);
        if (!is_array($in) || count($in) > 80) {
            return [null, 'ساختار محتوا نامعتبر است (JSON)'];
        }
        $out = [];
        foreach ($in as $b) {
            if (!is_array($b) || !in_array($b['type'] ?? '', self::BLOCK_TYPES, true)) {
                return [null, 'نوع بلوک نامعتبر'];
            }
            $s = static fn($k, $max = 6000) => mb_substr(trim((string) ($b[$k] ?? '')), 0, $max);
            $blk = ['type' => $b['type']];
            switch ($b['type']) {
                case 'text': case 'tip': case 'warning':
                    $blk['body'] = $s('body');
                    break;
                case 'code':
                    $blk['lang'] = preg_match('/^[a-z0-9+#\-]{0,20}$/i', (string) ($b['lang'] ?? '')) ? $s('lang', 20) : '';
                    $blk['title'] = $s('title', 120);
                    $blk['code'] = rtrim(mb_substr((string) ($b['code'] ?? ''), 0, 6000));
                    $ex = is_array($b['explain'] ?? null) ? $b['explain'] : preg_split('/\R/u', (string) ($b['explain'] ?? ''));
                    $blk['explain'] = array_values(array_filter(array_map(fn($x) => mb_substr(trim((string) $x), 0, 400), $ex), 'strlen'));
                    break;
                case 'image':
                    $blk['url'] = $s('url', 500);
                    $blk['caption'] = $s('caption', 200);
                    break;
                case 'video': case 'link':
                    $blk['url'] = $s('url', 500);
                    $blk['title'] = $s('title', 200);
                    break;
            }
            if (isset($blk['url']) && !preg_match('~^https?://[^\s]+$~i', $blk['url'])) {
                return [null, 'آدرس بلوک‌های تصویر/ویدئو/لینک باید با https:// شروع شود'];
            }
            $out[] = $blk;
        }
        return [json_enc($out), null];
    }

    /* ---------------------------------------------------------------- delete */

    private function delete(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id && DB::val('SELECT 1 FROM `' . $this->table() . '` WHERE id = ?', [$id])) {
            DB::begin();
            try {
                if (isset($this->r['before_delete'])) {
                    ($this->r['before_delete'])($id);
                }
                DB::exec('DELETE FROM `' . $this->table() . '` WHERE id = ?', [$id]);
                DB::commit();
                App::audit('delete', $this->key, $id);
                App::flash('ok', 'حذف شد.');
            } catch (\Throwable $e) {
                DB::rollback();
                App::flash('err', 'حذف ناموفق بود: ' . $e->getMessage());
            }
        }
        App::redirect($this->backUrl());
    }
}
