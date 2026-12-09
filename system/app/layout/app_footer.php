<?php
    /* The footer follows the General settings card (site_name/site_tagline),
     * matching the header, and falls back to the compile-time defaults on a
     * fresh install. A blank tagline is omitted rather than printing a stray
     * dash. */
    $footer_site = trim((string) setting('site_name', APP_NAME));
    $footer_site = $footer_site === '' ? APP_NAME : $footer_site;
    $footer_tagline = trim((string) setting('site_tagline', APP_TAGLINE));
?>
            <!-- Footer -->
            <footer class="content-footer footer bg-footer-theme">
              <div class="container-xxl">
                <div
                  class="footer-container d-flex align-items-center justify-content-between py-4 flex-md-row flex-column"
                >
                  <div class="mb-2 mb-md-0">
                    &#169;
                    <?= date('Y') ?> <?= e($footer_site) ?><?php if ($footer_tagline !== ''): ?> — <?= e($footer_tagline) ?><?php endif; ?>.
                    <span class="text-body-secondary">All rights reserved.</span>
                  </div>
                </div>
              </div>
            </footer>
            <!-- / Footer -->
            <div class="content-backdrop fade"></div>
          </div>
          <!-- Content wrapper -->
        </div>
        <!-- / Layout page -->
      </div>
      <!-- Overlay -->
      <div class="layout-overlay layout-menu-toggle"></div>
      <!-- Drag Target Area To SlideIn Menu On Small Screens -->
      <div class="drag-target"></div>
    </div>
    <!-- / Layout wrapper -->
<?php if (($layout ?? 'member') !== 'plain' && auth_check()): ?>
<?php
    /* Global cart drawer (plan §5.2, Phase 4). A page view never writes:
     * CartService::state() only reads the member's active cart. Guarded so a
     * deploy that lands before migration 004 cannot blank every page. */
    $cart_drawer_state = [
        'cart'   => null,
        'items'  => [],
        'totals' => ['items' => 0, 'quantity' => 0, 'subtotal' => 0.0],
    ];

    try {
        $cart_drawer_state = (new CartService())->state((int) auth_user()['id']);
    } catch (Throwable $e) {
        error_log('[ecowealth] cart drawer unavailable: ' . $e->getMessage());
    }
?>
<?= View::partial('cart_offcanvas', ['state' => $cart_drawer_state]) ?>
    <div
      id="cartConfig"
      hidden
      data-count-url="<?= e(url('cart/count')) ?>"
      data-add-url="<?= e(url('cart/add')) ?>"
      data-update-url="<?= e(url('cart/update')) ?>"
      data-remove-url="<?= e(url('cart/remove')) ?>"
      data-cart-url="<?= e(url('cart')) ?>"
      data-csrf="<?= e(csrf_token()) ?>"
    ></div>
<?php endif; ?>
<?php
    /* A native POST (the product create/edit form) queues its surface in
     * the session; the landing page hands it to app-live.js, which
     * broadcasts it to the other open tabs. */
    $live_publish = class_exists('Live') ? Live::takePublished() : [];
    $live_json    = json_encode($live_publish, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($live_json === false) {
        $live_json = '[]';
    }
?>
    <div
      id="liveConfig"
      hidden
      data-publish="<?= e($live_json) ?>"
      data-channel="ecowealth:live:<?= e(trim(base_url(), '/')) ?>"
    ></div>
    <!-- Toast host + cart behaviour -->
    <div
      id="toastContainer"
      class="toast-container position-fixed end-0 p-3"
      aria-live="polite"
      aria-atomic="true"
    ></div>
    <!-- Core JS -->
    <!-- build:js assets/vendor/js/theme.js  -->
    <script src="<?= e(url('assets/vendor/libs/jquery/jquery.js')) ?>"></script>
    <script src="<?= e(url('assets/vendor/libs/popper/popper.js')) ?>"></script>
    <script src="<?= e(url('assets/vendor/js/bootstrap.js')) ?>"></script>
    <script src="<?= e(url('assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js')) ?>"></script>
    <script src="<?= e(url('assets/vendor/libs/hammer/hammer.js')) ?>"></script>
    <script src="<?= e(url('assets/vendor/libs/i18n/i18n.js')) ?>"></script>
    <script src="<?= e(url('assets/vendor/js/menu.js')) ?>"></script>
    <!-- endbuild -->
<?php foreach ($page_js as $js): ?>
    <script src="<?= e(asset_url($js)) ?>"></script>
<?php endforeach; ?>
    <!-- App JS -->
    <script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
    <script src="<?= e(asset_url('assets/js/app-cart.js')) ?>"></script>
    <script src="<?= e(asset_url('assets/js/app-live.js')) ?>"></script>
    <!-- Main JS -->
    <script src="<?= e(url('assets/js/main.js')) ?>"></script>
  </body>
</html>
<!-- beautify ignore:end -->
