document.addEventListener('DOMContentLoaded', function () {
    var startButton = document.getElementById('startUserGuide');
    var panel = document.getElementById('userGuidePanel');
    var backdrop = document.getElementById('userGuideBackdrop');
    var title = document.getElementById('userGuideTitle');
    var description = document.getElementById('userGuideText');
    var targetHint = document.getElementById('userGuideTargetHint');
    var count = document.getElementById('userGuideCount');
    var counter = document.getElementById('userGuideCounter');
    var progress = document.getElementById('userGuideProgress');
    var progressTrack = document.getElementById('userGuideProgressTrack');
    var previousButton = document.getElementById('userGuidePrevious');
    var nextButton = document.getElementById('userGuideNext');
    var closeButton = document.getElementById('userGuideClose');
    var dragHandle = panel ? panel.querySelector('.user-guide-panel-top') : null;

    if (!panel || !backdrop || !title || !description || !targetHint || !count || !counter || !progress || !progressTrack || !previousButton || !nextButton || !closeButton || !dragHandle) {
        return;
    }

    var garageSteps = [
        { target: '[data-guide="garage-overview"]', title: 'Garage Overview', text: 'This section displays your bicycles, saved plans, combined budget, and planned parts cost.' },
        { target: '[data-guide="build-bike"]', title: 'Build New Bike', text: 'Open the Bicycle Builder to create a bicycle profile and a new build plan.' },
        { target: '[data-guide="bicycle-profiles"]', title: 'Bicycle Profiles', text: 'Each bicycle card contains its saved build plans and related actions.' },
        { target: '[data-guide="edit-plan"]', title: 'Edit a Build', text: 'Choose Edit Plan beside a saved plan to update its bicycle details or selected parts.' },
        { target: '[data-guide="delete-plan"]', title: 'Delete a Build', text: 'Delete removes the selected plan after confirmation. Review the confirmation carefully before proceeding.' }
    ];

    var builderSteps = [
        { target: '[data-guide="builder-bike-type"]', screen: 'type', title: 'Choose a Bicycle Type', text: 'Choose the type of bicycle. The available components depend on this selection.' },
        { target: '[data-guide="builder-details"]', screen: 'type', title: 'Enter Bicycle Details', text: 'Add a bicycle name, plan name, optional brand and model, and the budget for this build. Adjust a saved plan budget from Build Budget.' },
        { target: '[data-guide="builder-2d-model"]', screen: 'model', title: 'Select Parts on the 2D Bicycle', text: 'Choose a component by selecting its marker on the illustration or its matching item in the component list. Selected parts remain in your build.' },
        { target: '[data-guide="builder-assembly-stages"]', screen: 'model', title: 'Assembly Stages and Part Counts', text: 'Each stage shows how many parts are selected. Green stages are complete and can be opened directly; locked stages stay unavailable until their requirements are met.' },
        { target: '[data-guide="builder-component-list"]', screen: 'model', title: 'Choose a Component', text: 'Select any visible component here to search for compatible product listings. You can skip other components and return later.' },
        { target: '[data-guide="builder-search-keyword"]', screen: 'search', title: 'Search for a Part', text: 'Enter product keywords to search for a part for the component you selected.' },
        { target: '[data-guide="builder-search-filter"]', screen: 'search', title: 'Filter Your Search', text: 'Choose whether to filter by brand or maximum budget, then enter the matching filter value.' },
        { target: '[data-guide="builder-results"]', screen: 'search', title: 'Compare Search Results', text: 'Review product details and prices. Select a listing to review it before adding it to your build.' },
        { target: '[data-guide="builder-confirm-actions"]', screen: 'confirm', title: 'Confirm a Selected Part', text: 'After checking the product and any fit warnings, add it to your bicycle or cancel and choose another listing.' },
        { target: '[data-guide="builder-review-summary"]', screen: 'review', title: 'Review Your Build', text: 'Check the bicycle type, plan budget, selected parts, estimated total, and remaining budget before saving. Open Review Build from the build screen to reach this review.' },
        { target: '[data-guide="builder-save"]', screen: 'review', title: 'Save Your Build', text: 'Save the new plan or update the existing plan here. Required information is checked when you save.' }
    ];

    var expensesSteps = [
        { target: '[data-guide="expenses-project"]', title: 'Choose a Build', text: 'Select the bicycle plan whose planned parts you want to manage.' },
        { target: '[data-guide="expenses-overview"]', title: 'Check Purchase Progress', text: 'See how many planned parts are paid for, the amount spent, and what remains planned.' },
        { target: '[data-guide="expenses-selection"]', title: 'Select Bought Parts', text: 'Select one part or several parts after you have bought them.' },
        { target: '[data-guide="expenses-payment-actions"]', title: 'Update Payment Status', text: 'Mark selected parts as paid when you buy them. A confirmation popup appears before the paid status is saved; cancel it to leave the parts unchanged. You can also return parts to planned.' },
        { target: '[data-guide="expenses-completion"]', title: 'Finish the Build', text: 'After every planned part is paid and you have assembled the bike, mark the build complete.' },
        { target: '[data-guide="expenses-history-link"]', title: 'Build History', text: 'Open the separate history page to review purchase activity, plan edits, and budget changes.' }
    ];

    var savingsSteps = [
        { target: '[data-guide="savings-overview"]', title: 'Build Budget Overview', text: 'Review the current combined plan budgets and estimated costs of selected parts.' },
        { target: '[data-guide="savings-project"]', title: 'Choose a Bike Plan', text: 'Select the plan whose allocated budget you want to change.' },
        { target: '[data-guide="savings-direction"]', title: 'Increase or Decrease', text: 'Choose whether this change adds to or reduces the selected plan budget.' },
        { target: '[data-guide="savings-amount"]', title: 'Enter the Change Amount', text: 'Enter a positive amount. A decrease cannot take the plan budget below zero.' },
        { target: '[data-guide="savings-notes"]', title: 'Add a Note', text: 'Optionally explain why the plan budget changed.' },
        { target: '[data-guide="budget-update"]', title: 'Confirm the Budget Update', text: 'Choose Update Plan Budget to review a confirmation before saving. Cancel if you do not want to apply the change.' },
        { target: '[data-guide="budget-history-link"]', title: 'Review Build History', text: 'Open Build History to see and remove budget, plan, and purchase history entries.' }
    ];

    var partsGuideSteps = [
        { target: '[data-guide="parts-guide-grid"]', title: 'Browse Bicycle Components', text: 'Browse the component cards to learn what each part does and which compatibility details matter.' },
        { target: '[data-guide="parts-purchases-link"]', title: 'Track Parts You Buy', text: 'Open Build Purchases to mark the parts in one of your saved plans as paid.' }
    ];

    var adminReportsSteps = [
        { target: '[data-guide="admin-reports-summary"]', title: 'System Overview', text: 'Review total users, bicycles, build plans, and the combined planned budget across the system.' },
        { target: '[data-guide="admin-reports-recent-users"]', title: 'Recent Registrations', text: 'See the latest registered accounts and open User Management to review all users.' }
    ];

    var adminUsersSteps = [
        { target: '[data-guide="admin-users-summary"]', title: 'Account Summary', text: 'Review totals for all users, administrators, regular users, active accounts, and disabled accounts.' },
        { target: '[data-guide="admin-users-filters"]', title: 'Search and Filter Accounts', text: 'Search by name or email, then filter by account role or active status. Clear the filters to restore the full list.' },
        { target: '[data-guide="admin-users-table"]', title: 'Manage Accounts', text: 'Review account details and use Disable, Enable, or Delete for other accounts. Each action asks for confirmation; your current account cannot be changed here.' }
    ];

    var adminBicyclesSteps = [
        { target: '[data-guide="admin-bicycles-summary"]', title: 'Bicycle Summary', text: 'Review the total registered bicycles and the number of users who own bicycles.' },
        { target: '[data-guide="admin-bicycles-search"]', title: 'Find a Bicycle', text: 'Search by bicycle name, type, brand, model, or owner. Clear the search to show all bicycles.' },
        { target: '[data-guide="admin-bicycles-table"]', title: 'Browse Bicycle Records', text: 'Review bicycle details and owner information. Select a column heading to sort, then use pagination to browse more records.' }
    ];

    var adminBuildPlansSteps = [
        { target: '[data-guide="admin-build-plans-summary"]', title: 'Build Plan Summary', text: 'Review the number of saved plans, combined planned budgets, and selected-part costs across all users.' },
        { target: '[data-guide="admin-build-plans-filters"]', title: 'Find Build Plans', text: 'Search by build name, bicycle, or owner, and filter by plan status. Clear filters to restore the full list.' },
        { target: '[data-guide="admin-build-plans-table"]', title: 'Review Plan Records', text: 'Compare each plan’s bicycle, owner, parts, cost, budget, status, and creation date. Sort columns or use pagination to browse records.' }
    ];

    var isGaragePage = document.querySelector('[data-guide="garage-overview"]') !== null;
    var isBuilderPage = document.getElementById('builderWizard') !== null;
    var isExpensesPage = document.querySelector('[data-guide="expenses-project"]') !== null;
    var isSavingsPage = document.querySelector('[data-guide="savings-overview"]') !== null;
    var isPartsGuidePage = document.querySelector('[data-guide="parts-guide-grid"]') !== null;
    var isAdminPage = document.body.classList.contains('admin-screen');
    var isAdminReportsPage = document.querySelector('[data-guide="admin-reports-page"]') !== null;
    var isAdminUsersPage = document.querySelector('[data-guide="admin-users-page"]') !== null;
    var isAdminBicyclesPage = document.querySelector('[data-guide="admin-bicycles-page"]') !== null;
    var isAdminBuildPlansPage = document.querySelector('[data-guide="admin-build-plans-page"]') !== null;

    var adminSteps = isAdminReportsPage ? adminReportsSteps :
        (isAdminUsersPage ? adminUsersSteps :
        (isAdminBicyclesPage ? adminBicyclesSteps :
        (isAdminBuildPlansPage ? adminBuildPlansSteps : [])));

    var steps = isAdminPage ? adminSteps :
        (isGaragePage ? garageSteps :
        (isBuilderPage ? builderSteps :
        (isExpensesPage ? expensesSteps :
        (isSavingsPage ? savingsSteps :
        (isPartsGuidePage ? partsGuideSteps : [])))));

    if (!steps.length) {
        return;
    }

    var availableSteps = [];
    var currentStep = 0;
    var highlightedElement = null;
    var originalScreen = null;
    var originalProgress = null;
    var builderChangedByUser = false;
    var panelMovedByUser = false;
    var panelDrag = null;
    var positionFrame = null;
    var observer = null;
    var builderObserver = null;
    var panelResizeObserver = null;

    function isVisible(element) {
        if (!element || !element.isConnected || !element.getClientRects().length) {
            return false;
        }
        var style = window.getComputedStyle(element);
        return style.display !== 'none' && style.visibility !== 'hidden';
    }

    function removeHighlight() {
        if (highlightedElement) {
            highlightedElement.classList.remove('user-guide-highlight');
            highlightedElement = null;
        }
    }

    function rememberCurrentScreen() {
        var activeScreen = document.querySelector('.builder-screen.active:not([hidden])') || document.querySelector('.builder-screen:not([hidden])');
        var activeProgress = document.querySelector('.builder-progress-step.active');
        originalScreen = activeScreen ? activeScreen.id : null;
        originalProgress = activeProgress ? activeProgress.getAttribute('data-progress') : null;
    }

    function showBuilderScreen(screenName) {
        if (!screenName) {
            return;
        }
        Array.prototype.forEach.call(document.querySelectorAll('.builder-screen'), function (screen) {
            var isActive = screen.getAttribute('data-step') === screenName;
            screen.hidden = !isActive;
            screen.classList.toggle('active', isActive);
        });
        Array.prototype.forEach.call(document.querySelectorAll('.builder-progress-step'), function (step) {
            step.classList.toggle('active', step.getAttribute('data-progress') === screenName);
        });
    }

    function restoreBuilderScreen() {
        if (builderChangedByUser || !originalScreen) {
            return;
        }
        var screen = document.getElementById(originalScreen);
        if (screen) {
            showBuilderScreen(screen.getAttribute('data-step'));
        }
        if (originalProgress) {
            var progressStep = document.querySelector('.builder-progress-step[data-progress="' + originalProgress + '"]');
            if (progressStep) {
                Array.prototype.forEach.call(document.querySelectorAll('.builder-progress-step'), function (step) {
                    step.classList.toggle('active', step === progressStep);
                });
            }
        }
        originalScreen = null;
        originalProgress = null;
    }

    function clamp(value, minimum, maximum) {
        return Math.max(minimum, Math.min(value, maximum));
    }

    function positionPanel() {
        positionFrame = null;
        if (panel.hidden) {
            return;
        }

        var margin = 12;
        var viewportWidth = document.documentElement.clientWidth || window.innerWidth;
        var viewportHeight = Math.min(window.innerHeight, document.documentElement.clientHeight || window.innerHeight);
        if (window.visualViewport) {
            viewportWidth = Math.min(viewportWidth, window.visualViewport.width);
            viewportHeight = Math.min(viewportHeight, window.visualViewport.height);
        }
        panel.style.maxHeight = Math.max(0, viewportHeight - margin * 2) + 'px';
        panel.style.right = 'auto';
        panel.style.bottom = 'auto';
        var panelRect = panel.getBoundingClientRect();
        var maxLeft = Math.max(margin, viewportWidth - panelRect.width - margin);
        var maxTop = Math.max(margin, viewportHeight - panelRect.height - margin);
        var left = panelMovedByUser ? parseFloat(panel.style.left) : maxLeft;
        var top = panelMovedByUser ? parseFloat(panel.style.top) : maxTop;
        panel.style.left = clamp(Number.isFinite(left) ? left : maxLeft, margin, maxLeft) + 'px';
        panel.style.top = clamp(Number.isFinite(top) ? top : maxTop, margin, maxTop) + 'px';
    }

    function schedulePosition() {
        if (positionFrame === null && !panel.hidden) {
            positionFrame = window.requestAnimationFrame(positionPanel);
        }
    }

    function dragPanel(event) {
        if (event.button !== 0 || event.target.closest('button')) {
            return;
        }

        var rect = panel.getBoundingClientRect();
        panelMovedByUser = true;
        panel.style.right = 'auto';
        panel.style.bottom = 'auto';
        panelDrag = {
            pointerId: event.pointerId,
            offsetX: event.clientX - rect.left,
            offsetY: event.clientY - rect.top
        };
        dragHandle.setPointerCapture(event.pointerId);
        dragHandle.classList.add('is-dragging');
        event.preventDefault();
    }

    function movePanel(event) {
        if (!panelDrag || event.pointerId !== panelDrag.pointerId) {
            return;
        }

        var margin = 12;
        var rect = panel.getBoundingClientRect();
        var viewportWidth = document.documentElement.clientWidth || window.innerWidth;
        var viewportHeight = Math.min(window.innerHeight, document.documentElement.clientHeight || window.innerHeight);
        if (window.visualViewport) {
            viewportWidth = Math.min(viewportWidth, window.visualViewport.width);
            viewportHeight = Math.min(viewportHeight, window.visualViewport.height);
        }
        var maxLeft = Math.max(margin, viewportWidth - rect.width - margin);
        var maxTop = Math.max(margin, viewportHeight - rect.height - margin);
        panel.style.left = clamp(event.clientX - panelDrag.offsetX, margin, maxLeft) + 'px';
        panel.style.top = clamp(event.clientY - panelDrag.offsetY, margin, maxTop) + 'px';
    }

    function stopPanelDrag(event) {
        if (!panelDrag || event.pointerId !== panelDrag.pointerId) {
            return;
        }
        panelDrag = null;
        dragHandle.classList.remove('is-dragging');
    }

    function showPendingMessage(step) {
        if (step.dynamic) {
            description.textContent = step.waitingText || 'This control appears after the page loads its content. Continue when you are ready.';
        } else if (step.waitForTarget) {
            description.textContent = step.waitingText || 'Make the highlighted control visible to continue this step.';
        } else {
            description.textContent = step.text + ' This element is currently unavailable; use Next or Previous to continue.';
        }
    }

    function refreshCurrentTarget(scrollToTarget) {
        if (panel.hidden || !availableSteps.length) {
            return;
        }

        var step = availableSteps[currentStep];
        var target = document.querySelector(step.target);
        if (!isVisible(target)) {
            target = null;
        }

        if (target !== highlightedElement) {
            removeHighlight();
            highlightedElement = target;
            if (highlightedElement) {
                highlightedElement.classList.add('user-guide-highlight');
                description.textContent = step.text;
                targetHint.textContent = 'Highlighted on this page';
                if (scrollToTarget) {
                    highlightedElement.scrollIntoView({
                        behavior: window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                        block: 'center',
                        inline: 'nearest'
                    });
                }
            } else {
                showPendingMessage(step);
                targetHint.textContent = 'Waiting for this element';
            }
        }
        schedulePosition();
    }

    function observePageChanges() {
        if (window.MutationObserver) {
            observer = new MutationObserver(function () {
                refreshCurrentTarget(true);
            });
            observer.observe(document.body, { childList: true, subtree: true });
            var sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                observer.observe(sidebar, { attributes: true, attributeFilter: ['class'] });
            }

            if (isBuilderPage) {
                builderObserver = new MutationObserver(function () {
                    var step = availableSteps[currentStep];
                    var activeScreen = document.querySelector('.builder-screen.active:not([hidden])');
                    if (step && step.screen && activeScreen && activeScreen.getAttribute('data-step') !== step.screen) {
                        builderChangedByUser = true;
                    }
                });
                Array.prototype.forEach.call(document.querySelectorAll('.builder-screen'), function (screen) {
                    builderObserver.observe(screen, { attributes: true, attributeFilter: ['class', 'hidden'] });
                });
            }
        }
        if (window.ResizeObserver) {
            panelResizeObserver = new ResizeObserver(schedulePosition);
            panelResizeObserver.observe(panel);
        }
        document.addEventListener('scroll', schedulePosition, true);
        window.addEventListener('resize', schedulePosition);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', schedulePosition);
            window.visualViewport.addEventListener('scroll', schedulePosition);
        }
    }

    function stopObservingPageChanges() {
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        if (builderObserver) {
            builderObserver.disconnect();
            builderObserver = null;
        }
        if (panelResizeObserver) {
            panelResizeObserver.disconnect();
            panelResizeObserver = null;
        }
        document.removeEventListener('scroll', schedulePosition, true);
        window.removeEventListener('resize', schedulePosition);
        if (window.visualViewport) {
            window.visualViewport.removeEventListener('resize', schedulePosition);
            window.visualViewport.removeEventListener('scroll', schedulePosition);
        }
    }

    function closeGuide() {
        removeHighlight();
        panel.hidden = true;
        backdrop.hidden = true;
        document.body.classList.remove('user-guide-active');
        stopObservingPageChanges();
        if (isBuilderPage) {
            restoreBuilderScreen();
        }
        currentStep = 0;
        if (startButton) {
            startButton.focus();
        }
    }

    function showStep(index) {
        if (index < 0 || index >= availableSteps.length) {
            closeGuide();
            return;
        }

        currentStep = index;
        var step = availableSteps[currentStep];
        if (isBuilderPage && step.screen) {
            showBuilderScreen(step.screen);
        }

        removeHighlight();
        title.textContent = step.title;
        count.textContent = 'STEP ' + (currentStep + 1) + ' OF ' + availableSteps.length;
        counter.textContent = 'Step ' + (currentStep + 1) + ' of ' + availableSteps.length;
        var progressValue = Math.round((currentStep + 1) / availableSteps.length * 100);
        progress.style.width = progressValue + '%';
        progressTrack.setAttribute('aria-valuenow', String(progressValue));
        previousButton.disabled = currentStep === 0;
        nextButton.textContent = currentStep === availableSteps.length - 1 ? 'Finish' : 'Next';
        description.textContent = step.text;

        var target = document.querySelector(step.target);
        if (isVisible(target)) {
            highlightedElement = target;
            highlightedElement.classList.add('user-guide-highlight');
            targetHint.textContent = 'Highlighted on this page';
            highlightedElement.scrollIntoView({
                behavior: window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                block: 'center',
                inline: 'nearest'
            });
        } else {
            highlightedElement = null;
            showPendingMessage(step);
            targetHint.textContent = 'Waiting for this element';
        }

        schedulePosition();
    }

    function startGuide() {
        panelMovedByUser = false;
        availableSteps = steps.filter(function (step) {
            return step.dynamic || step.waitForTarget || document.querySelector(step.target) !== null;
        });

        if (!availableSteps.length) {
            title.textContent = 'Guide unavailable';
            description.textContent = 'There are no guide steps available for this page right now.';
            count.textContent = 'HELP';
            counter.textContent = '';
            progress.style.width = '0%';
            progressTrack.setAttribute('aria-valuenow', '0');
            panel.hidden = false;
            backdrop.hidden = false;
            closeButton.focus();
            schedulePosition();
            return;
        }

        if (isBuilderPage) {
            rememberCurrentScreen();
            builderChangedByUser = false;
        }

        panel.hidden = false;
        backdrop.hidden = false;
        document.body.classList.add('user-guide-active');
        observePageChanges();
        showStep(0);
        panel.focus();
    }

    if (startButton) {
        startButton.addEventListener('click', startGuide);
    }

    dragHandle.addEventListener('pointerdown', dragPanel);
    dragHandle.addEventListener('pointermove', movePanel);
    dragHandle.addEventListener('pointerup', stopPanelDrag);
    dragHandle.addEventListener('pointercancel', stopPanelDrag);

    var mobileMenuToggle = document.getElementById('mobileMenuToggle');
    var mobileMenuClose = document.getElementById('mobileMenuClose');
    function refreshAfterMobileMenuTransition() {
        window.setTimeout(function () {
            refreshCurrentTarget(true);
        }, 320);
    }

    if (mobileMenuToggle) {
        mobileMenuToggle.addEventListener('click', refreshAfterMobileMenuTransition);
    }
    if (mobileMenuClose) {
        mobileMenuClose.addEventListener('click', refreshAfterMobileMenuTransition);
    }

    previousButton.addEventListener('click', function () {
        if (currentStep > 0) {
            showStep(currentStep - 1);
        }
    });

    nextButton.addEventListener('click', function () {
        if (currentStep < availableSteps.length - 1) {
            showStep(currentStep + 1);
        } else {
            closeGuide();
        }
    });

    closeButton.addEventListener('click', closeGuide);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !panel.hidden) {
            closeGuide();
        }
    });

    if (isExpensesPage && /(?:^|&)guide=1(?:&|$)/.test(window.location.search.substring(1))) {
        startGuide();
    }
});
