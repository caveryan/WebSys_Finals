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

    if (!panel || !backdrop || !title || !description || !targetHint || !count || !counter || !progress || !progressTrack || !previousButton || !nextButton || !closeButton) {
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
        { target: '[data-guide="builder-existing-bike"]', screen: 'type', title: 'Choose an Existing Bicycle', text: 'Select a saved bicycle or leave this blank to start a new bicycle build.' },
        { target: '[data-guide="builder-bike-type"]', screen: 'type', title: 'Choose a Bicycle Type', text: 'Choose the type of bicycle. The available components depend on this selection.' },
        { target: '[data-guide="builder-details"]', screen: 'type', title: 'Enter Bicycle Details', text: 'Add a bicycle name, plan name, optional brand and model, and a target budget. These details can be edited later.' },
        { target: '[data-guide="builder-2d-model"]', screen: 'model', title: 'Select Parts on the 2D Bicycle', text: 'Choose a component by selecting its marker on the illustration or its matching item in the component list. Selected parts remain in your build.' },
        { target: '[data-guide="builder-assembly-stages"]', screen: 'model', title: 'Optional Assembly Stages', text: 'Use these controls to browse assembly topics in any order. The assembly guide is optional and does not limit the five main Builder steps.' },
        { target: '[data-guide="builder-component-list"]', screen: 'model', title: 'Choose a Component', text: 'Select any visible component here to search for compatible product listings. You can skip other components and return later.' },
        { target: '[data-guide="builder-search-keyword"]', screen: 'search', title: 'Search for a Part', text: 'Enter product keywords to search for a part for the component you selected.' },
        { target: '[data-guide="builder-search-filter"]', screen: 'search', title: 'Filter Your Search', text: 'Choose whether to filter by brand or maximum budget, then enter the matching filter value.' },
        { target: '[data-guide="builder-results"]', screen: 'search', title: 'Compare Search Results', text: 'Review product details and prices. Select a listing to review it before adding it to your build.' },
        { target: '[data-guide="builder-confirm-actions"]', screen: 'confirm', title: 'Confirm a Selected Part', text: 'After checking the product and any fit warnings, add it to your bicycle or cancel and choose another listing.' },
        { target: '[data-guide="builder-review-summary"]', screen: 'review', title: 'Review Your Build', text: 'Check the bicycle type, target budget, selected parts, estimated total, and remaining budget before saving.' },
        { target: '[data-guide="builder-save"]', screen: 'review', title: 'Save Your Build', text: 'Save the new plan or update the existing plan. Required information is checked when you save.' }
    ];

    var expensesSteps = [
        { target: '[data-guide="expenses-project"]', title: 'Choose a Build', text: 'Select the bicycle plan whose planned parts you want to manage.' },
        { target: '[data-guide="expenses-overview"]', title: 'Check Purchase Progress', text: 'See how many planned parts are paid for, the amount spent, and what remains planned.' },
        { target: '[data-guide="expenses-selection"]', title: 'Select Bought Parts', text: 'Select one part or several parts after you have bought them.' },
        { target: '[data-guide="expenses-payment-actions"]', title: 'Update Payment Status', text: 'Mark selected parts as paid, or return them to planned if you need to correct a status.' },
        { target: '[data-guide="expenses-completion"]', title: 'Finish the Build', text: 'After every planned part is paid and you have assembled the bike, mark the build complete.' },
        { target: '[data-guide="expenses-history"]', title: 'Build History', text: 'Review when parts changed between paid and planned, and when the build was completed or reopened.' }
    ];

    var savingsSteps = [
        { target: '[data-guide="savings-overview"]', title: 'Savings Overview', text: 'These totals show your recorded savings, combined build budgets, and remaining savings goal.' },
        { target: '[data-guide="savings-project"]', title: 'Choose a Build Plan', text: 'Select the bicycle build associated with this savings entry.' },
        { target: '[data-guide="savings-amount"]', title: 'Enter Savings Amount', text: 'Enter the amount you set aside.' },
        { target: '[data-guide="savings-date"]', title: 'Set the Savings Date', text: 'Choose when the money was added to your savings.' },
        { target: '[data-guide="savings-notes"]', title: 'Add an Optional Note', text: 'Use notes to explain the contribution, such as a weekly deposit.' },
        { target: '[data-guide="savings-save"]', title: 'Record Savings', text: 'Save adds the contribution to your savings records and updates the totals.' },
        { target: '[data-guide="savings-history"]', title: 'Review Recent Savings', text: 'The latest entries appear here. Use View Full History to see all records.' }
    ];

    var partsGuideSteps = [
        { target: '[data-guide="parts-guide-grid"]', title: 'Browse Bicycle Components', text: 'Browse the component cards to learn what each part does and which compatibility details matter.' },
        { target: '[data-guide="parts-purchases-link"]', title: 'Track Parts You Buy', text: 'Open Build Purchases to mark the parts in one of your saved plans as paid.' }
    ];

    var isGaragePage = document.querySelector('[data-guide="garage-overview"]') !== null;
    var isBuilderPage = document.querySelector('[data-guide="builder-existing-bike"]') !== null;
    var isExpensesPage = document.querySelector('[data-guide="expenses-overview"]') !== null;
    var isSavingsPage = document.querySelector('[data-guide="savings-overview"]') !== null;
    var isPartsGuidePage = document.querySelector('[data-guide="parts-guide-grid"]') !== null;

    var steps = isGaragePage ? garageSteps :
        (isBuilderPage ? builderSteps :
        (isExpensesPage ? expensesSteps :
        (isSavingsPage ? savingsSteps :
        (isPartsGuidePage ? partsGuideSteps : []))));

    if (!steps.length) {
        return;
    }

    var availableSteps = [];
    var currentStep = 0;
    var highlightedElement = null;
    var originalScreen = null;
    var originalProgress = null;
    var builderChangedByUser = false;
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
        var gap = 12;
        var viewportWidth = document.documentElement.clientWidth;
        var viewportHeight = Math.min(window.innerHeight, document.documentElement.clientHeight);
        if (window.visualViewport) {
            viewportWidth = Math.min(viewportWidth, window.visualViewport.width);
            viewportHeight = Math.min(viewportHeight, window.visualViewport.height);
        }
        panel.style.maxHeight = Math.max(0, viewportHeight - margin * 2) + 'px';
        panel.style.right = 'auto';
        panel.style.bottom = 'auto';
        panel.style.left = margin + 'px';
        panel.style.top = margin + 'px';

        var panelRect = panel.getBoundingClientRect();
        var panelWidth = panelRect.width;
        var panelHeight = panelRect.height;
        var maxLeft = Math.max(margin, viewportWidth - panelWidth - margin);
        var maxTop = Math.max(margin, viewportHeight - panelHeight - margin * 2);
        var position = { left: maxLeft, top: maxTop };

        if (highlightedElement && isVisible(highlightedElement)) {
            var targetRect = highlightedElement.getBoundingClientRect();
            var centeredLeft = targetRect.left + (targetRect.width - panelWidth) / 2;
            var navigationRects = [];
            Array.prototype.forEach.call(document.querySelectorAll('#mobileMenuToggle, #mobileMenuClose'), function (control) {
                if (!isVisible(control)) {
                    return;
                }
                var rect = control.getBoundingClientRect();
                if (rect.right > 0 && rect.bottom > 0 && rect.left < viewportWidth && rect.top < viewportHeight) {
                    navigationRects.push(rect);
                }
            });
            var candidates = [
                { left: centeredLeft, top: targetRect.bottom + gap },
                { left: centeredLeft, top: targetRect.top - panelHeight - gap },
                { left: targetRect.right + gap, top: targetRect.top + (targetRect.height - panelHeight) / 2 },
                { left: targetRect.left - panelWidth - gap, top: targetRect.top + (targetRect.height - panelHeight) / 2 },
                position
            ];
            var smallestNavigationOverlap = Infinity;
            var smallestTargetOverlap = Infinity;

            candidates.forEach(function (candidate) {
                var left = clamp(candidate.left, margin, maxLeft);
                var top = clamp(candidate.top, margin, maxTop);
                var overlapWidth = Math.max(0, Math.min(left + panelWidth, targetRect.right) - Math.max(left, targetRect.left));
                var overlapHeight = Math.max(0, Math.min(top + panelHeight, targetRect.bottom) - Math.max(top, targetRect.top));
                var targetOverlap = overlapWidth * overlapHeight;
                var navigationOverlap = 0;
                navigationRects.forEach(function (rect) {
                    var width = Math.max(0, Math.min(left + panelWidth, rect.right) - Math.max(left, rect.left));
                    var height = Math.max(0, Math.min(top + panelHeight, rect.bottom) - Math.max(top, rect.top));
                    navigationOverlap += width * height;
                });

                if (navigationOverlap < smallestNavigationOverlap ||
                    (navigationOverlap === smallestNavigationOverlap && targetOverlap < smallestTargetOverlap)) {
                    smallestNavigationOverlap = navigationOverlap;
                    smallestTargetOverlap = targetOverlap;
                    position = { left: left, top: top };
                }
            });
        }

        panel.style.left = clamp(position.left, margin, maxLeft) + 'px';
        panel.style.top = clamp(position.top, margin, maxTop) + 'px';
    }

    function schedulePosition() {
        if (positionFrame === null && !panel.hidden) {
            positionFrame = window.requestAnimationFrame(positionPanel);
        }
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
