
<?php if (logged_in() && !in_array(isset($currentPage) ? $currentPage : '', array('login.php', 'register.php', 'logout.php', 'dashboard.php', 'account.php'), true)): ?>
    <div class="user-guide-backdrop" id="userGuideBackdrop" aria-hidden="true" hidden></div>
    <section class="user-guide-panel" id="userGuidePanel" role="dialog" aria-modal="false" aria-labelledby="userGuideTitle" aria-describedby="userGuideText" tabindex="-1" hidden>
        <div class="user-guide-panel-top" id="userGuideDragHandle" title="Hold and drag to move this guide">
            <p class="user-guide-label" id="userGuideCount">INTERACTIVE GUIDE</p>
            <span class="user-guide-drag-hint" aria-hidden="true">Hold to move</span>
            <button type="button" class="user-guide-close" id="userGuideClose" aria-label="Close guide">×</button>
        </div>
        <h3 id="userGuideTitle">Application Guide</h3>
        <p class="user-guide-target-hint" id="userGuideTargetHint">Highlighted on this page</p>
        <p id="userGuideText"></p>
        <div class="user-guide-progress" id="userGuideProgressTrack" role="progressbar" aria-label="Guide progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
            <div class="user-guide-progress-fill" id="userGuideProgress"></div>
        </div>
        <div class="user-guide-panel-actions">
            <span class="user-guide-counter" id="userGuideCounter"></span>
            <div class="user-guide-buttons">
                <button type="button" class="user-guide-button" id="userGuidePrevious">Previous</button>
                <button type="button" class="user-guide-button primary" id="userGuideNext">Next</button>
            </div>
        </div>
    </section>
<?php endif; ?>
</main>
<?php if (isset($currentPage) && in_array($currentPage, array('login.php', 'register.php', 'logout.php'))): ?>
<?php elseif (logged_in()): ?>
</div>
</div>
<?php else: ?>
</div>
<?php endif; ?>
<?php if (logged_in()): ?>
<script src="<?= h(url('assets/js/mobile-menu.js')) ?>?v=<?= filemtime(__DIR__ . '/../assets/js/mobile-menu.js') ?>"></script>
<?php if (!in_array(isset($currentPage) ? $currentPage : '', array('login.php', 'register.php', 'logout.php', 'dashboard.php', 'account.php'), true)): ?>
<?php
$userGuideScriptPath = __DIR__ . '/../assets/js/user-guide.js';
$userGuideScriptVersion = is_file($userGuideScriptPath) ? filemtime($userGuideScriptPath) : APP_VERSION;
?>
<script src="<?= h(url('assets/js/user-guide.js')) ?>?v=<?= h($userGuideScriptVersion) ?>"></script>
<?php endif; ?>
<?php endif; ?>
<?php
$passwordVisibilityScriptPath = __DIR__ . '/../assets/js/password-visibility.js';
$passwordVisibilityScriptVersion = is_file($passwordVisibilityScriptPath) ? filemtime($passwordVisibilityScriptPath) : APP_VERSION;
?>
<script src="<?= h(url('assets/js/password-visibility.js')) ?>?v=<?= h($passwordVisibilityScriptVersion) ?>"></script>
</body>
</html>
