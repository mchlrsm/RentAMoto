            </main>
        </section>
    </div>

    <!-- Subscribers render into these; publishers never touch the DOM. -->
    <div id="toast-stack" class="toast-stack" aria-live="polite"></div>

    <script src="<?php echo e(asset('assets/app.js')); ?>"></script>
    <script src="<?php echo e(asset('assets/notifications.js')); ?>" defer></script>
    <?php foreach ($pageScripts ?? [] as $pageScript): ?>
        <script src="<?php echo e(asset($pageScript)); ?>" defer></script>
    <?php endforeach; ?>
</body>
</html>
