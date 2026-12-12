<?php
declare(strict_types=1);

/* ==============================================================
 *  AdminProductController — product catalogue management
 *  (plan §7 Phase 2; reference: AdminController::shopProducts,
 *  saveShopProduct, productStatus, deleteShopProduct)
 *
 *  Every action is admin-guarded by the router; POSTs are CSRF
 *  checked centrally. XHR requests get JSON (the status / delete
 *  buttons use it when JS is available); plain forms fall back to
 *  a flash + redirect so the page works without JavaScript.
 *
 *  Phase 17B adds the repeat-purchase configuration to the same form:
 *  the P.V. field in *Pricing & stock*, the ten-row ladder card after
 *  *Details* and the `?unilevel=on|off` list filter. The ladder and
 *  the two product columns are saved atomically and audited once as
 *  `product.unilevel.update` when anything actually changed.
 * ============================================================== */

final class AdminProductController
{
    /** @param array<string, string> $params */
    public function index(array $params = []): void
    {
        /* The same URL is both the page and its feed: X-Live: 1 turns
         * the request into JSON fragments. That keeps Paginator::url()
         * and the per-page form pointing at /admin/products rather than
         * a separate feed path. */
        if (Live::isFeedRequest()) {
            $this->feed();
            return;
        }

        $data = $this->listContext();

        View::page('admin', 'admin/products/index', $data + [
            'page_title'  => 'Products',
            'current_nav' => 'admin.products',
            'live'        => $this->liveMeta(),
            'page_css'    => ['assets/vendor/libs/sweetalert2/sweetalert2.css'],
            'page_js'     => [
                'assets/vendor/libs/sweetalert2/sweetalert2.js',
                'assets/js/app-confirm.js',
            ],
        ]);
    }

    /**
     * Build the list data once for both the page and its JSON feed.
     *
     * @return array{
     *   products: list<array<string, mixed>>,
     *   pager: Paginator,
     *   filters: array{q: string, status: string, unilevel: string, binary: string},
     *   stats: array{total:int, active:int, inactive:int, out_of_stock:int},
     *   references: array<int, array{orders:int, carts:int, packages:int, awards:int}>,
     *   available: array<int, int>,
     *   repeat_totals: array<int, float>
     *   binary_status: array<int, array{binary_enabled:int, pv:float, points:int}>
     * }
     */
    private function listContext(): array
    {
        $filters = [
            'q'        => Request::string('q'),
            'status'   => Request::string('status'),
            'unilevel' => Request::string('unilevel'),
            'binary'   => Request::string('binary'),
        ];

        $pager    = Paginator::fromTableRequest(Product::countAdmin($filters));
        $products = Product::adminList($filters, $pager);
        $ids      = array_map(static fn (array $row): int => (int) $row['id'], $products);

        return [
            'products'      => $products,
            'pager'         => $pager,
            'filters'       => $filters,
            'stats'         => Product::stats(),
            'references'    => Product::referencesMap($ids),
            'available'     => StockService::availableMap($ids),
            'repeat_totals' => ProductUnilevel::totalsMap($ids),
            'binary_status' => Product::binaryStatusMap($ids),
        ];
    }

    /**
     * Live-update metadata for the initial page render.
     *
     * @return array{surface:string, enabled:bool, revision:int, etag:string, interval:int}
     */
    private function liveMeta(): array
    {
        return Live::meta(
            'admin.products',
            Live::scope($_GET, (int) (auth_user()['id'] ?? 0))
        );
    }

    /**
     * JSON feed for the open list page.
     *
     * The 304 check runs before listContext(), so an unchanged surface
     * costs one primary-key lookup and no page data queries. The session
     * is closed first: two tabs polling at once must not serialize on
     * PHP's default file session lock.
     */
    private function feed(): void
    {
        $userId = (int) (auth_user()['id'] ?? 0);

        /* Prime the token while the session is still writable; the row
         * fragments render csrf_field() after the lock is released. */
        csrf_token();
        session_write_close();

        $surface = 'admin.products';

        try {
            $revision = Live::revision($surface);
            $etag     = Live::etag($surface, $revision, Live::scope($_GET, $userId));

            if (Live::matchesIfNoneMatch(Request::header('If-None-Match'), $etag)) {
                Live::notModified($etag);
            }

            Live::json($etag, $this->feedPayload($revision, $etag, $this->listContext()));
        } catch (Throwable $e) {
            error_log('[ecowealth] product live feed failed: ' . $e->getMessage());
            Live::jsonError('Could not refresh the product list. Please try again.', 500);
        }
    }

    /**
     * Render the feed payload. Public so the view tests can assert the
     * fragments without going through json_response()'s exit.
     *
     * @param array{
     *   products: list<array<string, mixed>>,
     *   pager: Paginator,
     *   filters: array{q: string, status: string, unilevel: string, binary: string},
     *   stats: array{total:int, active:int, inactive:int, out_of_stock:int},
     *   references: array<int, array{orders:int, carts:int, packages:int, awards:int}>,
     *   available: array<int, int>,
     *   repeat_totals: array<int, float>
     * } $data
     * @return array<string, mixed>
     */
    public function feedPayload(int $revision, string $etag, array $data): array
    {
        return [
            'ok'         => true,
            'surface'    => 'admin.products',
            'revision'   => $revision,
            'etag'       => $etag,
            'fragments'  => [
                'product-stats' => View::capture('admin/products/_stats', [
                    'stats' => $data['stats'],
                ]),
                'product-rows' => View::capture('admin/products/_rows', [
                    'products'   => $data['products'],
                    'references' => $data['references'],
                    'available'  => $data['available'],
                    'filters'    => $data['filters'],
                    'repeat_totals' => $data['repeat_totals'],
                ]),
                'product-pagination' => View::capture('admin/products/_pagination', [
                    'pager'       => $data['pager'],
                    'pager_label' => 'Products',
                ]),
            ],
            'meta' => [
                'page'      => $data['pager']->page,
                'pages'     => $data['pager']->pages,
                'total'     => $data['pager']->total,
                'per_page'  => $data['pager']->perPage,
                'canonical' => $this->canonicalListUrl($data['pager']),
            ],
        ];
    }

    /** The list URL with an out-of-range page clamped to a real page. */
    private function canonicalListUrl(Paginator $pager): string
    {
        $query = [];

        foreach ($_GET as $key => $value) {
            if (is_scalar($value) && $key !== 'XTransformPort') {
                $query[(string) $key] = (string) $value;
            }
        }

        unset($query['page']);

        if ($pager->page > 1) {
            $query['page'] = (string) $pager->page;
        }

        $qs = http_build_query($query);

        return url('admin/products' . ($qs !== '' ? '?' . $qs : ''));
    }

    /** @param array<string, string> $params */
    public function create(array $params = []): void
    {
        $this->forgetInputWhenClean();

        $payload = old_payload();

        View::page('admin', 'admin/products/form', [
            'page_title'  => 'New product',
            'current_nav' => 'admin.products',
            'product'     => null,
            'current'     => $payload['input'] ?? self::defaults(),
            /* A new product is pre-filled with the reference ladder but its
             * switch is off — nothing is enabled by default (plan §6 Rule 8, D-11). */
            'unilevel'    => $payload['unilevel'] ?? ProductUnilevel::forForm(ProductUnilevel::referencePreset()),
            'page_js'     => [
                'assets/js/app-product-unilevel.js',
                'assets/js/app-product-binary.js',
                'assets/js/app-ladder-toolbar.js',
            ],
        ]);
    }

    /** @param array<string, string> $params */
    public function edit(array $params = []): void
    {
        $product = Product::find((int) ($params['id'] ?? 0));

        if ($product === null) {
            View::error(404);
        }

        $this->forgetInputWhenClean();

        $payload = old_payload();

        View::page('admin', 'admin/products/form', [
            'page_title'  => 'Edit product',
            'current_nav' => 'admin.products',
            'product'     => $product,
            'current'     => $payload['input'] ?? $product,
            'unilevel'    => $payload['unilevel']
                ?? ProductUnilevel::forForm(ProductUnilevel::levels((int) $product['id'])),
            'page_js'     => [
                'assets/js/app-product-unilevel.js',
                'assets/js/app-product-binary.js',
                'assets/js/app-ladder-toolbar.js',
            ],
        ]);
    }

    /** @param array<string, string> $params */
    public function save(array $params = []): void
    {
        $id       = (int) Request::post('product_id', 0);
        $existing = $id > 0 ? Product::find($id) : null;

        if ($id > 0 && $existing === null) {
            View::error(404);
        }

        $input = [
            'name'              => Request::string('name'),
            'sku'               => Request::string('sku'),
            'price'             => Request::string('price'),
            'pv'                => Request::string('pv'),
            'stock'             => Request::string('stock'),
            'sort_order'        => Request::string('sort_order'),
            'short_description' => Request::string('short_description'),
            'category'          => Request::string('category'),
            'pack_size'         => Request::string('pack_size'),
            'description'       => Request::string('description'),
            'status'            => Request::string('status', 'active'),
            'unilevel_base'     => Request::string('unilevel_base', 'auto'),
            'unilevel_enabled'  => Request::post('unilevel_enabled') === '1' ? '1' : '0',
            'royalty_enabled'   => Request::post('royalty_enabled') === '1' ? '1' : '0',
            'binary_enabled'    => BinaryService::enabled() && Request::post('binary_enabled') === '1' ? '1' : '0',
        ];

        $levelsInput = ProductUnilevel::fromInput(
            is_array($_POST['unilevel_levels'] ?? null) ? $_POST['unilevel_levels'] : []
        );

        /* Two validators, two key spaces: the product fields and the ladder
         * (`unilevel_levels.*`, including the `sum` cross-field error). */
        $errors  = Product::validate($input, $id > 0 ? $id : null);
        $errors += ProductUnilevel::validate($levelsInput, $input['unilevel_enabled'] === '1');

        $imageUrl = $existing['image_url'] ?? null;

        /* Uploads only run once the text fields are valid, so a rejected
         * form never leaves an orphan file behind. */
        if ($errors === []) {
            $file       = $_FILES['image'] ?? null;
            $hasUpload  = is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $removeImage = Request::post('remove_image') === '1';

            if ($hasUpload) {
                $upload = UploadService::replace($imageUrl === null ? null : (string) $imageUrl, $file, 'products');

                if ($upload['ok']) {
                    $imageUrl = $upload['path'];
                } else {
                    $errors['image'] = (string) $upload['error'];
                }
            } elseif ($removeImage) {
                if ($imageUrl !== null) {
                    UploadService::remove((string) $imageUrl);
                }
                $imageUrl = null;
            }
        }

        if ($errors !== []) {
            errors_set($errors);
            old_set($input);
            old_payload_set(['input' => $input, 'unilevel' => $levelsInput]);
            redirect($id > 0 ? 'admin/products/' . $id . '/edit' : 'admin/products/new');
        }

        $input['image_url'] = $imageUrl;

        /* The row, the two repeat-purchase columns and the ten ladder rows
         * are written in one transaction. When the configuration actually
         * changed, Product::save() also writes the `product.unilevel.update`
         * audit entry inside that same transaction (plan §6 T9). */
        Product::save($input, $id > 0 ? $id : null, $levelsInput, auth_user());

        old_clear();
        old_payload_clear();
        flash_set('success', $id > 0 ? 'Product updated.' : 'Product created.');

        /* The form keeps its native POST/redirect flow. Queue every
         * affected surface so the landing page broadcasts to other tabs. */
        Live::publish(['admin.products', 'admin.dashboard']);

        redirect('admin/products');
    }

    /** @param array<string, string> $params */
    public function status(array $params = []): void
    {
        $id      = (int) ($params['id'] ?? 0);
        $status  = Request::string('status');
        $product = Product::find($id);

        if ($product === null) {
            if (Request::wantsJson()) {
                json_response(['ok' => false, 'message' => 'Product not found.'], 404);
            }
            View::error(404);
        }

        $name    = (string) $product['name'];
        $changed = (string) $product['status'] !== $status;

        try {
            Product::setStatus($id, $status);
            $ok      = true;
            $message = $status === 'inactive'
                ? '“' . $name . '” is now disabled — it is hidden from the shop.'
                : '“' . $name . '” is now enabled and visible in the shop.';
        } catch (Throwable $e) {
            error_log('[ecowealth] product status failed: ' . $e->getMessage());
            $ok      = false;
            $message = 'Could not update the product status. Please try again.';
        }

        $changed = $ok && $changed;

        if (Request::wantsJson()) {
            /* The client broadcasts and refreshes only when this is true. */
            json_response([
                'ok'          => $ok,
                'changed'     => $changed,
                'message'     => $message,
                'status'      => $status,
                'invalidates' => $changed ? ['admin.products', 'admin.dashboard'] : [],
            ], $ok ? 200 : 422);
        }

        if ($changed) {
            Live::publish(['admin.products', 'admin.dashboard']);
        }

        flash_set($ok ? 'success' : 'danger', $message);
        redirect('admin/products');
    }

    /** @param array<string, string> $params */
    public function delete(array $params = []): void
    {
        $result = Product::delete((int) ($params['id'] ?? 0));

        /* Name every reference that blocks the delete — the remedies differ
         * (order history is permanent, a cart line can be emptied, a package
         * can be edited). */
        $parts = [];
        if (($result['orders'] ?? 0) > 0) {
            $parts[] = 'order history';
        }
        if (($result['carts'] ?? 0) > 0) {
            $parts[] = 'a member’s cart';
        }
        if (($result['packages'] ?? 0) > 0) {
            $parts[] = 'a package';
        }
        if (($result['awards'] ?? 0) > 0) {
            $parts[] = 'a repeat-purchase award';
        }

        $message = match (true) {
            $result['ok'] => 'Product deleted.',
            $result['reason'] === 'missing' => 'Product not found.',
            default => 'Cannot delete: this product appears in ' . implode(' and ', $parts) . '.',
        };

        if (Request::wantsJson()) {
            json_response([
                'ok'          => $result['ok'],
                'message'     => $message,
                'invalidates' => $result['ok'] ? ['admin.products', 'admin.dashboard'] : [],
            ], $result['ok'] ? 200 : 422);
        }

        if ($result['ok']) {
            Live::publish(['admin.products', 'admin.dashboard']);
        }

        flash_set($result['ok'] ? 'success' : 'danger', $message);
        redirect('admin/products');
    }

    /**
     * A form opened without pending validation errors should show the
     * database values, not leftover input from an earlier failed submit.
     * (errors_all() primes the per-request cache the view reads next.)
     *
     * The ladder travels through `old_payload()` (a nested array), so it is
     * cleared here too — a clean edit page must read the stored ladder.
     */
    private function forgetInputWhenClean(): void
    {
        if (errors_all() === []) {
            old_clear();
            old_payload_clear();
        }
    }

    /**
     * A blank product form: the catalogue columns plus the repeat-purchase
     * switch off and the base at *Auto* (plan §6 Rule 8).
     *
     * @return array<string, mixed>
     */
    private static function defaults(): array
    {
        return [
            'name'              => '',
            'sku'               => '',
            'price'             => '',
            'pv'                => '',
            'stock'             => '0',
            'sort_order'        => '0',
            'short_description' => '',
            'description'       => '',
            'status'            => 'active',
            'image_url'         => null,
            'unilevel_enabled'  => '0',
            'unilevel_base'     => 'auto',
            'royalty_enabled'   => '0',
            'binary_enabled'    => '0',
        ];
    }
}
