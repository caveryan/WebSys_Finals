
document.addEventListener('DOMContentLoaded', () => {
    const config = window.BICYCLE_BUILDER || {};
    const initial = config.initial || {};
    const components = config.components || {};
    const componentMap = config.bikeComponentMap || {};
    const $ = id => document.getElementById(id);
    const searchPanel = $('step-search');
    const customizerContent = $('componentCustomizerContent');
    if (searchPanel && customizerContent) {
        customizerContent.appendChild(searchPanel);
        searchPanel.hidden = false;
    }
    const screens = [...document.querySelectorAll('.builder-screen')];
    const visitedSteps = new Set();
    const userDraftScope = config.userId || 'user';
    const editingProjectId = Number(config.projectId || 0);
    let draftToken = '';
    if (editingProjectId <= 0) {
        const builderUrl = new URL(window.location.href);
        draftToken = builderUrl.searchParams.get('draft') || '';
        if (!/^[a-zA-Z0-9-]{8,64}$/.test(draftToken)) {
            draftToken = window.crypto && typeof window.crypto.randomUUID === 'function'
                ? window.crypto.randomUUID()
                : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
            builderUrl.searchParams.set('draft', draftToken);
            window.history.replaceState(window.history.state, '', builderUrl.pathname + builderUrl.search + builderUrl.hash);
        }
        try { localStorage.removeItem(`bicycle-builder-draft:${userDraftScope}:new`); } catch (_) {}
    }
    const draftScope = editingProjectId > 0 ? String(editingProjectId) : `new:${draftToken}`;
    const draftKey = `bicycle-builder-draft:${userDraftScope}:${draftScope}`;
    const money = value => '₱' + Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const listedPrice = product => {
        const price = Number(product && product.price);
        return Number.isFinite(price) && price > 0 ? money(price) : 'Price unavailable';
    };
    const allowedComponents = (type = bikeType()) => componentMap[type] || Object.keys(components);
    const componentDescriptions = {
        frame: 'Choose the foundation of your bicycle. Its fit standards affect several other components.',
        fork: 'Find a fork that fits your frame, wheel size, axle, and brake setup.',
        handlebar: 'Choose a handlebar that suits your riding position and stem clamp.',
        stem: 'Match the stem to your handlebar clamp and preferred reach.',
        headset: 'Select a headset that fits the frame and fork steerer.',
        grips: 'Choose grips that fit your handlebar and riding style.',
        saddle: 'Pick a saddle for your intended riding position and comfort.',
        seatpost: 'Match the seatpost diameter to the frame seat tube.',
        seat_clamp: 'Choose a clamp that fits the frame seat tube and seatpost.',
        front_tire: 'Find a front tire that fits the wheel size and available frame or fork clearance.',
        rear_tire: 'Find a rear tire that fits the wheel size and available frame clearance.',
        crankset: 'Choose a crankset that works with your bottom bracket and drivetrain.',
        bottom_bracket: 'Match the bottom bracket to the frame shell and crankset.',
        pedals: 'Select pedals suited to your riding style and crank threads.',
        chain: 'Choose a chain that matches your drivetrain speed.',
        cassette: 'Match the cassette or rear cog to the freehub and drivetrain speed.',
        shifter: 'Choose a shifter that matches your drivetrain and speed count.',
        front_derailleur: 'Find a front derailleur compatible with your frame, crankset, and shifter.',
        rear_derailleur: 'Match the rear derailleur to your cassette and drivetrain speed.',
        front_brake: 'Choose a front brake that matches the fork mount and wheel or rotor setup.',
        rear_brake: 'Choose a rear brake that matches the frame mount and wheel or rotor setup.',
        motor: 'Choose an electric motor that fits your frame and intended use.',
        battery: 'Find a battery compatible with your selected electric drive system.',
        controller: 'Choose a controller or display intended for your electric drive system.',
        cargo_rack: 'Choose a rack that fits your frame and intended cargo load.'
    };
    const componentModelKeys = {
        frame: ['frame'],
        fork: ['fork'],
        handlebar: ['handlebar'],
        stem: ['stem'],
        headset: ['headset'],
        grips: ['grips'],
        saddle: ['saddle'],
        seatpost: ['seatpost'],
        seat_clamp: ['seat_clamp'],
        wheelset: ['wheelset', 'front_tire', 'rear_tire'],
        front_tire: ['front_tire'],
        rear_tire: ['rear_tire'],
        crankset: ['crankset'],
        bottom_bracket: ['bottom_bracket'],
        pedals: ['pedals'],
        chain: ['chain'],
        cassette: ['cassette'],
        shifter: ['shifter'],
        front_derailleur: ['front_derailleur'],
        rear_derailleur: ['rear_derailleur'],
        front_brake: ['front_brake'],
        rear_brake: ['rear_brake'],
        motor: ['motor'],
        battery: ['battery'],
        controller: ['controller'],
        cargo_rack: ['cargo_rack']
    };
    const componentIconPaths = {
        frame: 'M4 19 8 6h6l6 13h-6L8 6m6 13-2-8',
        fork: 'M12 3v8m0 0L6 20m6-9 6 9m-6-9-3-3m3 3 3-3',
        handlebar: 'M4 8h4l2 6h4l2-6h4m-10 6v3m4-3v3',
        stem: 'M12 4v11m0-7h7m-7 7-3 5',
        headset: 'M5 8h14M7 8v8h10V8m-5-5v5',
        grips: 'M4 8h5m6 0h5M9 8l2 7h2l2-7',
        saddle: 'M4 13q8-7 16 0l-2 2H6zM12 15v4',
        seatpost: 'M12 4v16m-3-3h6',
        seat_clamp: 'M5 9h14v6H5zM8 12h8',
        wheelset: 'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18m0 3v12m-6-6h12m-10-4 8 8m0-8-8 8',
        front_tire: 'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18m-6 3 2 2m8 8 2 2m0-12-2 2m-8 8-2 2',
        rear_tire: 'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18m-6 3 2 2m8 8 2 2m0-12-2 2m-8 8-2 2',
        crankset: 'M12 12 7 6m5 6 6 5m-6-5a3 3 0 1 0 0 6 3 3 0 1 0 0-6m-8-8h4m8 12h4',
        bottom_bracket: 'M12 4v16m-8-8h16m-5-5 5 5-5 5m-6-10-5 5 5 5',
        pedals: 'M12 5v10m-6 0h12m-9 0-2 4m8-4 2 4',
        chain: 'M8 8 6 6a3 3 0 0 0-4 4l4 4a3 3 0 0 0 4 0l2-2m4 4 2 2a3 3 0 0 0 4-4l-4-4a3 3 0 0 0-4 0l-2 2m-5-4 6 6',
        cassette: 'M12 3v3m0 12v3M3 12h3m12 0h3m-16-5 3 2m10 6 3 2m0-10-3 2m-10 6-3 2m7-8a4 4 0 1 0 0 8 4 4 0 1 0 0-8',
        shifter: 'M5 7h14v10H5zM8 10h8m-8 4h5',
        front_derailleur: 'M5 5h14m-7 0v5m-5 0h10l2 9H7z',
        rear_derailleur: 'M6 4h12m-6 0v6l-4 4 2 6h8l2-6-4-4',
        front_brake: 'M5 5h14m-12 0 2 5m10-5-2 5M7 10h10l-2 9H9z',
        rear_brake: 'M5 5h14m-12 0 2 5m10-5-2 5M7 10h10l-2 9H9z',
        motor: 'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18m2-5-5 7h4l-1 5 5-7h-4z',
        battery: 'M7 6h10v13H7zM10 3h4v3h-4m0 4-1 3h3l-1 3',
        controller: 'M5 5h14v14H5zM8 9h8m-8 4h5',
        cargo_rack: 'M4 8h16l-2 10H6zM7 8l2-4h6l2 4m-8 4h6'
    };
    let restoredDraft = null;
    try {
        const saved = localStorage.getItem(draftKey);
        if (saved) {
            const parsed = JSON.parse(saved);
            if (parsed && Number(parsed.projectId || 0) === Number(config.projectId || 0) &&
                parsed.parts && typeof parsed.parts === 'object' && !Array.isArray(parsed.parts)) {
                const parts = {};
                Object.keys(components).forEach(key => {
                    if (parsed.parts[key] && typeof parsed.parts[key] === 'object' && !Array.isArray(parsed.parts[key])) {
                        parts[key] = parsed.parts[key];
                    }
                });
                restoredDraft = { ...parsed, parts };
            }
        }
    } catch (error) {
        const status = $('draftSaveStatus');
        if (status) status.textContent = 'Could not restore the local draft; the saved plan is still available.';
    }
    if (restoredDraft && Number(config.projectId || 0) > 0 && initial.updatedAt) {
        const localTime = Date.parse(restoredDraft.savedAt || '');
        const serverTime = Date.parse(initial.updatedAt);
        if (Number.isFinite(serverTime) && (!Number.isFinite(localTime) || serverTime > localTime + 1000)) {
            try { localStorage.removeItem(draftKey); } catch (_) {}
            restoredDraft = null;
            const status = $('draftSaveStatus');
            if (status) status.textContent = 'Loaded the newer saved plan; the older local draft was cleared.';
        }
    }
    const draft = { ...(initial.parts || {}), ...((restoredDraft && restoredDraft.parts) || {}) };
    const bicycleTypes = Array.isArray(config.bikeTypes) ? config.bikeTypes : [];
    let selectedBicycleId = Number(restoredDraft ? restoredDraft.bicycleId || 0 : initial.bicycleId || 0);
    let previewBikeType = bicycleTypes.includes(restoredDraft && restoredDraft.bikeType) ? restoredDraft.bikeType
        : bicycleTypes.includes(initial.bikeType) ? initial.bikeType
            : bicycleTypes[0] || 'Custom Build';
    const restoredComponent = restoredDraft && restoredDraft.activeComponent;
    let activeComponent = restoredComponent &&
        (componentMap[restoredDraft.bikeType] || Object.keys(components)).includes(restoredComponent)
        ? restoredComponent
        : '';
    let assemblyStageId = restoredDraft && restoredDraft.assemblyStageId || 'frame';
    let pendingProduct = null;
    let budgetOverrideConfirmed = false;
    let compatibilityOverrideConfirmed = false;
    let compatibilityResult = null;
    let comparisonProducts = [];
    let appliedPriceMin = 0;
    let compatibilityFilters = {};
    let showAllResults = false;
    let searchPage = 1;
    let searchParams = null;
    let searchProducts = [];
    let isLoadingMore = false;
    let searchRequestId = 0;
    let previewedComponentKey = '';
    let planSaved = false;
    let isSavingPlan = false;
    const assemblyStageDefinitions = [
        { id: 'frame', label: 'Frame', description: 'Start with a frame that matches your bicycle type.', components: ['frame'], required: ['frame'] },
        { id: 'fork', label: 'Fork', description: 'Choose a fork that fits the frame and intended riding style.', components: ['fork'], required: ['fork'] },
        { id: 'headset', label: 'Headset', description: 'Choose a headset that matches the frame and fork steerer.', components: ['headset'], required: ['headset'] },
        { id: 'handlebar-stem', label: 'Handlebar and Stem', description: 'Set up the handlebar, stem, and grips for your riding position.', components: ['handlebar', 'stem', 'grips'], required: ['handlebar', 'stem'] },
        { id: 'wheelset', label: 'Wheelset', description: 'Select a wheelset that matches the frame, fork, and bicycle type.', components: ['wheelset'], required: ['wheelset'] },
        { id: 'tires', label: 'Tires', description: 'Choose front and rear tires with suitable wheel size and frame clearance.', components: ['front_tire', 'rear_tire'], required: ['front_tire', 'rear_tire'] },
        { id: 'brakes', label: 'Brakes', description: 'Check brake type and mounting compatibility before selecting parts.', components: ['front_brake', 'rear_brake'], required: ['front_brake', 'rear_brake'] },
        { id: 'drivetrain', label: 'Drivetrain', description: 'Choose the drivetrain parts that apply to this bicycle type.', components: ['crankset', 'bottom_bracket', 'chain', 'cassette', 'shifter', 'front_derailleur', 'rear_derailleur'], required: ['crankset', 'chain'] },
        { id: 'seat', label: 'Seat and Seatpost', description: 'Choose a saddle, seatpost, and a matching seat clamp where available.', components: ['saddle', 'seatpost', 'seat_clamp'], required: ['saddle', 'seatpost'] },
        { id: 'pedals-accessories', label: 'Pedals and Accessories', description: 'Finish with pedals and any bicycle-type-specific accessories.', components: ['pedals', 'motor', 'battery', 'controller', 'cargo_rack'], required: ['pedals'] }
    ];
    const allowedAssemblyStages = (type = bikeType()) => {
        const allowed = new Set(allowedComponents(type));
        return assemblyStageDefinitions.map(stage => ({
            ...stage,
            components: stage.components.filter(key => allowed.has(key)),
            required: stage.required.filter(key => allowed.has(key))
        }));
    };
    function bikeType() {
        return $('bikeTypeValue')?.value || initial.bikeType || '';
    }
    function safeUrl(value) {
        if (typeof value !== 'string' || value.trim() === '') return '';
        try {
            const url = new URL(value, window.location.href);
            return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
        } catch (_) {
            return '';
        }
    }
    function jsonCompatibility(part) {
        let value = part && part.compatibility ? part.compatibility : {};
        if (typeof value === 'string') {
            try {
                value = JSON.parse(value);
            } catch (_) {
                value = {};
            }
        }
        return value && typeof value === 'object' ? value : {};
    }
    function meta(part, field) {
        const value = jsonCompatibility(part)[field];
        return value === undefined || value === null || value === '' ? null : value;
    }
    function setText(id, value) {
        const element = $(id);
        if (element) element.textContent = value;
    }
    function setElementVisible(element, visible) {
        if (element.namespaceURI === 'http://www.w3.org/2000/svg') {
            element.style.display = visible ? '' : 'none';
            return;
        }
        element.hidden = !visible;
    }
    function saveDraftLocally() {
        const status = $('draftSaveStatus');
        try {
            localStorage.setItem(draftKey, JSON.stringify({
                projectId: Number(config.projectId || 0),
                bicycleId: selectedBicycleId,
                bicycleName: $('bicycleName').value,
                bikeType: bikeType(),
                buildName: $('buildName').value,
                bikeBrand: $('bikeBrand').value,
                bikeModel: $('bikeModel').value,
                budget: $('targetBudget').value,
                parts: draft,
                assemblyStageId,
                activeComponent,
                savedAt: new Date().toISOString()
            }));
            if (status) status.textContent = 'Draft saved on this device';
        } catch (_) {
            if (status) status.textContent = 'Local draft storage is unavailable';
        }
    }
    function showStep(step) {
        if (step === 'review') renderReview();
        if (step === 'save') renderFinalReview();
        visitedSteps.add(step);
        screens.forEach(screen => {
            const active = screen.dataset.step === step;
            screen.hidden = !active;
            screen.classList.toggle('active', active);
        });
        document.querySelectorAll('[data-progress]').forEach(item => {
            const itemStep = item.dataset.progress;
            const current = itemStep === step;
            item.disabled = !visitedSteps.has(itemStep);
            item.classList.toggle('active', current);
            item.classList.toggle('completed', !current && visitedSteps.has(itemStep));
            if (current) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    window.showBicycleBuilderStep = showStep;
    function setBikeType(type) {
        if (!type) return;
        const previousType = bikeType();
        const allowed = new Set(allowedComponents(type));
        const partsToRemove = previousType && previousType !== type
            ? Object.keys(draft).filter(key => !allowed.has(key))
            : [];
        if (partsToRemove.length && !window.confirm(
            `Switching to ${type} will remove these incompatible selections: ${partsToRemove.map(key => components[key] || key).join(', ')}. Continue?`
        )) {
            previewBikeType = previousType;
            showSetupBikePreview(previousType, 0);
            return false;
        }
        $('bikeTypeValue').value = type;
        if (previousType && previousType !== type) {
            partsToRemove.forEach(key => { delete draft[key]; });
        }
        setText('typeMessage', '');
        setText('modelTitle', 'Build & Customize Studio');
        setText('modelSubtitle', `Customize your ${type} one component at a time.`);
        setText('bikeSelectionStatus', 'Selected: ' + type);
        const selectButton = $('confirmBikeType');
        if (selectButton) selectButton.textContent = 'Selected ✓';
        setText('bikeDiagramLabel', `${type} 2D Model`);
        document.querySelectorAll('#interactiveBikeSvg g[data-component]').forEach(element => {
            setElementVisible(element, allowed.has(element.dataset.component));
        });
        if (window.renderBuilderBikeModels) window.renderBuilderBikeModels(type);
        updateSummary();
        saveDraftLocally();
        return true;
    }
    function showSetupBikePreview(type, direction) {
        if (!bicycleTypes.includes(type)) return;
        previewBikeType = type;
        const heading = $('setupBikeTypeName');
        heading.textContent = type.toUpperCase();
        heading.dataset.bikeType = type;
        const artwork = document.querySelector('.bike-select-artwork');
        const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (artwork) {
            artwork.classList.remove('is-changing', 'from-left', 'from-right');
            if (!reduceMotion) {
                artwork.classList.add(direction < 0 ? 'from-left' : 'from-right', 'is-changing');
                window.setTimeout(() => artwork.classList.remove('is-changing', 'from-left', 'from-right'), 260);
            }
        }
        if (window.renderSetupBikePreview) window.renderSetupBikePreview(type);
        const selected = bikeType() === type;
        setText('bikeSelectionStatus', selected ? 'Selected: ' + type : 'Previewing ' + type + ' · Select to confirm');
        const selectButton = $('confirmBikeType');
        if (selectButton) selectButton.textContent = selected ? 'Selected ✓' : 'Select Bicycle';
    }
    function budgetValue() {
        const value = Number($('targetBudget').value || 0);
        return Number.isFinite(value) && value > 0 ? value : 0;
    }
    function totalCost() {
        return Object.values(draft).reduce((sum, part) => sum + Number(part.price || 0), 0);
    }
    function remainingBudgetForComponent(key = activeComponent) {
        const budget = budgetValue();
        if (!budget) return null;
        const currentPartCost = Number(draft[key] && draft[key].price || 0);
        return budget - (totalCost() - currentPartCost);
    }
    function productBudgetState(product, key = activeComponent) {
        const remaining = remainingBudgetForComponent(key);
        const price = Number(product && product.price);
        if (remaining === null) return { state: 'unset', remaining: null, price };
        if (!Number.isFinite(price) || price <= 0) return { state: 'unknown', remaining, price };
        const overage = price - remaining;
        return overage > 0
            ? { state: 'over', remaining, price, overage }
            : { state: 'within', remaining, price, overage: 0 };
    }
    const compatibilityGroups = [
        { field: 'wheel_size', slots: ['frame', 'fork', 'wheelset', 'front_tire', 'rear_tire'] },
        { field: 'brake_mount', slots: ['frame', 'fork', 'wheelset', 'front_brake', 'rear_brake'] },
        { field: 'speed_count', slots: ['shifter', 'rear_derailleur', 'cassette', 'chain'] },
        { field: 'clamp_diameter', slots: ['handlebar', 'stem'] },
        { field: 'seatpost_diameter', slots: ['frame', 'seatpost'] },
        { field: 'seat_tube_diameter', slots: ['frame', 'seat_clamp'] },
        { field: 'axle_type', slots: ['fork', 'frame', 'wheelset'] },
        { field: 'hub_spacing', slots: ['frame', 'fork', 'wheelset'] },
        { field: 'bottom_bracket_type', slots: ['frame', 'bottom_bracket'] },
        { field: 'freehub_type', slots: ['wheelset', 'cassette'] }
    ];
    function checkCompatibility(candidate, slot, current) {
        const warnings = [];
        const candidateMeta = jsonCompatibility(candidate);
        let unverified = Object.keys(candidateMeta).length === 0;
        compatibilityGroups.forEach(group => {
            if (!group.slots.includes(slot)) return;
            const value = meta(candidate, group.field);
            group.slots.forEach(otherSlot => {
                if (otherSlot === slot || !current[otherSlot]) return;
                const existingValue = meta(current[otherSlot], group.field);
                if (value === null || existingValue === null) {
                    unverified = true;
                    return;
                }
                if (String(value).trim().toLowerCase() === String(existingValue).trim().toLowerCase()) return;
                const newLabel = components[slot] || slot;
                const oldLabel = components[otherSlot] || otherSlot;
                let message = `Fit check: This ${newLabel} has a different ${group.field.replaceAll('_', ' ')} value from your ${oldLabel}.`;
                const messages = {
                    wheel_size: `Wheel-size mismatch: This ${newLabel} is ${candidateMeta.wheel_size_label || value}, but your ${oldLabel} is ${jsonCompatibility(current[otherSlot]).wheel_size_label || existingValue}.`,
                    brake_mount: `Brake fit mismatch: This ${newLabel} uses ${value}, but your ${oldLabel} uses ${existingValue}.`,
                    speed_count: `Gear mismatch: This ${newLabel} is ${value}-speed, but your ${oldLabel} is ${existingValue}-speed.`,
                    clamp_diameter: `Handlebar fit mismatch: The ${newLabel} uses ${value}mm, but your ${oldLabel} uses ${existingValue}mm.`,
                    seatpost_diameter: `Seatpost fit mismatch: This ${newLabel} is ${value}mm, but your ${oldLabel} requires ${existingValue}mm.`,
                    seat_tube_diameter: `Seat clamp fit mismatch: This ${newLabel} fits ${value}mm, but your ${oldLabel} requires ${existingValue}mm.`,
                    axle_type: `Wheel and axle fit mismatch: This ${newLabel} has ${value}, but your ${oldLabel} has ${existingValue}.`,
                    hub_spacing: `Wheel and axle fit mismatch: This ${newLabel} has ${value}, but your ${oldLabel} has ${existingValue}.`,
                    bottom_bracket_type: `Bottom bracket fit mismatch: This ${newLabel} uses ${value}, but your ${oldLabel} uses ${existingValue}.`,
                    freehub_type: `Cassette fit mismatch: This ${newLabel} needs ${value}, but your ${oldLabel} has ${existingValue}.`
                };
                warnings.push({
                    field: group.field,
                    relatedSlot: otherSlot,
                    message: messages[group.field] || message
                });
            });
        });
        const tireSlots = ['front_tire', 'rear_tire'];
        const frameSlots = ['frame', 'fork'];
        const tires = tireSlots.includes(slot)
            ? [{ slot, part: candidate }]
            : frameSlots.includes(slot)
                ? tireSlots.filter(key => current[key]).map(key => ({ slot: key, part: current[key] }))
                : [];
        const frames = frameSlots.includes(slot)
            ? [{ slot, part: candidate }]
            : tireSlots.includes(slot)
                ? frameSlots.filter(key => current[key]).map(key => ({ slot: key, part: current[key] }))
                : [];
        tires.forEach(tire => frames.forEach(frame => {
            const width = Number(meta(tire.part, 'tire_width_mm'));
            const clearance = Number(meta(frame.part, 'max_tire_width_mm'));
            if (!width || !clearance) {
                unverified = true;
            } else if (width > clearance) {
                warnings.push({
                    field: 'tire_clearance',
                    relatedSlot: frame.slot,
                    message: `Tire clearance mismatch: This tire is ${width}mm wide, but your ${components[frame.slot] || frame.slot} allows up to ${clearance}mm.`
                });
            }
        }));
        return { warnings, unverified };
    }
    function suggestedFilters(slot) {
        const filters = {};
        compatibilityGroups.forEach(group => {
            if (!group.slots.includes(slot)) return;
            const existing = group.slots.find(key =>
                key !== slot && draft[key] && meta(draft[key], group.field) !== null
            );
            if (existing) filters[group.field] = meta(draft[existing], group.field);
        });
        if (['front_tire', 'rear_tire'].includes(slot)) {
            const frame = ['frame', 'fork'].find(key =>
                draft[key] && meta(draft[key], 'max_tire_width_mm') !== null
            );
            if (frame) filters.max_tire_width_mm = meta(draft[frame], 'max_tire_width_mm');
        }
        return filters;
    }
    function hasValidComponentSelection(key) {
        const part = draft[key];
        if (!part || typeof part !== 'object' || Array.isArray(part) || part.component_key !== key ||
            typeof part.title !== 'string' || part.title.trim() === '') return false;
        const price = part.price;
        if (typeof price !== 'number' && (typeof price !== 'string' || price.trim() === '')) return false;
        return Number.isFinite(Number(price)) && Number(price) >= 0;
    }
    function hasValidFrameSelection() {
        return hasValidComponentSelection('frame');
    }
    function missingAssemblyComponents(stage) {
        return stage.required.filter(key => !hasValidComponentSelection(key));
    }
    function incompatibleAssemblyComponents(stage, stages = allowedAssemblyStages()) {
        const stageIndex = stages.findIndex(item => item.id === stage.id);
        if (stageIndex < 0) return [];
        const relevantParts = {};
        stages.slice(0, stageIndex).forEach(previousStage => {
            previousStage.components.forEach(key => {
                if (draft[key]) relevantParts[key] = draft[key];
            });
        });
        stage.components.forEach(key => {
            if (draft[key]) relevantParts[key] = draft[key];
        });
        return stage.required.filter(key => {
            const part = draft[key];
            if (!part) return false;
            const current = { ...relevantParts };
            delete current[key];
            return checkCompatibility(part, key, current).warnings.length > 0;
        });
    }
    function getAssemblyStageIssues(stage, stages = allowedAssemblyStages()) {
        return {
            missing: missingAssemblyComponents(stage),
            incompatible: incompatibleAssemblyComponents(stage, stages)
        };
    }
    function isAssemblyStageComplete(stage, stages = allowedAssemblyStages()) {
        if (stage.id !== 'frame' && !hasValidFrameSelection()) return false;
        const issues = getAssemblyStageIssues(stage, stages);
        return !issues.missing.length && !issues.incompatible.length;
    }
    function renderComponentNavigation(stages, stageIndex) {
        const navigation = $('componentNavigation');
        if (!navigation) return;
        navigation.replaceChildren();
        stages.forEach((stage, index) => {
            const group = document.createElement('section');
            group.className = 'component-nav-group';
            if (stage.components.length > 1) {
                const heading = document.createElement('h4');
                heading.textContent = stage.label;
                group.appendChild(heading);
            }
            stage.components.forEach(key => {
                const button = document.createElement('button');
                const selected = hasValidComponentSelection(key);
                const required = stage.required.includes(key);
                const currentParts = { ...draft };
                delete currentParts[key];
                const fit = selected ? checkCompatibility(draft[key], key, currentParts) : null;
                const needsFitReview = selected && (draft[key].forced_incompatible || fit.warnings.length > 0);
                const complete = isAssemblyStageComplete(stage, stages);
                const locked = index > stageIndex && !complete &&
                    (index !== stageIndex + 1 || !isAssemblyStageComplete(stages[stageIndex], stages));
                button.type = 'button';
                button.className = 'component-nav-item';
                button.classList.toggle('is-current', key === activeComponent);
                button.classList.toggle('is-selected', selected);
                button.classList.toggle('is-optional', !required);
                button.classList.toggle('is-locked', locked);
                button.classList.toggle('has-fit-warning', needsFitReview);
                button.disabled = locked;
                button.setAttribute('aria-current', key === activeComponent ? 'true' : 'false');
                button.setAttribute('aria-label', (components[key] || key) + ', ' +
                    (needsFitReview ? 'fit needs attention' : selected && fit.unverified ? 'specifications unavailable' : selected ? 'installed' : required ? 'required' : 'optional') +
                    (locked ? ', locked until earlier required parts are completed' : ''));
                if (locked) button.title = 'Complete the earlier required components to unlock this part.';
                const icon = document.createElement('span');
                icon.className = 'component-nav-icon';
                icon.setAttribute('aria-hidden', 'true');
                const iconSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                iconSvg.setAttribute('viewBox', '0 0 24 24');
                iconSvg.setAttribute('focusable', 'false');
                const iconPath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                iconPath.setAttribute('d', componentIconPaths[key] || 'M5 12h14m-7-7v14');
                iconSvg.appendChild(iconPath);
                icon.appendChild(iconSvg);
                const label = document.createElement('span');
                label.className = 'component-nav-label';
                label.textContent = components[key] || key;
                const status = document.createElement('span');
                status.className = 'component-nav-status';
                status.textContent = selected
                    ? needsFitReview
                        ? 'Fit warning'
                        : fit.unverified
                            ? 'Verify fit'
                            : '✓ Installed'
                    : locked
                        ? 'Locked'
                        : required
                            ? 'Required'
                            : 'Optional';
                button.append(icon, label, status);
                button.addEventListener('click', () => selectComponent(key));
                group.appendChild(button);
            });
            navigation.appendChild(group);
        });
    }
    function updateAssemblyStageUI() {
        const stages = allowedAssemblyStages();
        if (!stages.length) return;
        let stageIndex = stages.findIndex(stage => stage.id === assemblyStageId);
        if (stageIndex < 0 || (stageIndex > 0 && !hasValidFrameSelection())) {
            stageIndex = 0;
            assemblyStageId = stages[0].id;
        }
        if (!isAssemblyStageComplete(stages[stageIndex], stages)) {
            for (let index = 0; index < stageIndex; index += 1) {
                if (!isAssemblyStageComplete(stages[index], stages)) {
                    stageIndex = index;
                    assemblyStageId = stages[index].id;
                    break;
                }
            }
        }
        const stage = stages[stageIndex];
        setText('assemblyStageTitle', stage.label);
        updateBuildCompletion(stages);
        renderComponentNavigation(stages, stageIndex);
    }
    function syncAssemblyBrowser() {
        const stage = allowedAssemblyStages().find(item => item.id === assemblyStageId);
        if (!stage) return;
        if (!stage.components.length) {
            searchRequestId += 1;
            activeComponent = '';
            searchParams = null;
            searchProducts = [];
            return;
        }
        const key = stage.components.includes(activeComponent) ? activeComponent :
            stage.required.find(item => !draft[item]) ||
            stage.components.find(item => !draft[item]) ||
            stage.required[0] || stage.components[0];
        if (!key) return;
        if (activeComponent !== key || previewedComponentKey !== key) prepareComponentSearch(key);
        updateSummary();
    }
    function applicableComponentKeys(stages) {
        const allowed = new Set(allowedComponents());
        const keys = [];
        stages.forEach(stage => {
            stage.required.forEach(key => {
                if (allowed.has(key) && !keys.includes(key)) keys.push(key);
            });
        });
        return keys;
    }
    function isValidSelectedApplicablePart(key) {
        if (!hasValidComponentSelection(key)) return false;
        const part = draft[key];
        if (part.forced_incompatible) return false;
        if (key !== 'frame' && !hasValidFrameSelection()) return false;
        const current = { ...draft };
        delete current[key];
        return checkCompatibility(part, key, current).warnings.length === 0;
    }
    function updateBuildCompletion(stages) {
        const applicable = applicableComponentKeys(stages || allowedAssemblyStages());
        const total = applicable.length;
        const selected = applicable.filter(isValidSelectedApplicablePart).length;
        const percent = total ? Math.min(100, Math.round((selected / total) * 100)) : 0;
        setText('buildCompletionPercent', percent + '%');
        setText('buildCompletionCount', `${selected} of ${total} components selected`);
        const bar = $('buildCompletionBar');
        if (bar) bar.style.width = percent + '%';
        const track = $('buildCompletionBarTrack');
        if (track) {
            track.setAttribute('aria-valuenow', String(percent));
            track.setAttribute('aria-valuetext', `${selected} of ${total} components selected`);
        }
    }
    function updateSummary() {
        const entries = Object.entries(draft);
        const total = totalCost();
        const budget = budgetValue();
        const stages = allowedAssemblyStages();
        const allowed = new Set(allowedComponents());
        setText('modelPartTotal', money(total));
        setText('modelTargetBudget', budget ? money(budget) : 'Not set');
        setText('modelBudgetRemaining', budget ? money(budget - total) : 'Not set');
        updateBuildCompletion(stages);
        setText('liveSelectedCount', `${entries.length} part${entries.length === 1 ? '' : 's'}`);
        setText('builderSummaryCurrent', activeComponent ? (components[activeComponent] || activeComponent) : 'No component selected');
        const list = $('modelSelectedParts');
        list.replaceChildren();
        if (!entries.length) {
            const empty = document.createElement('p');
            empty.className = 'builder-empty-note';
            empty.textContent = 'No parts added yet. Choose a component from the current assembly stage to begin.';
            list.appendChild(empty);
        }
        entries.forEach(([key, part]) => {
            const row = document.createElement('div');
            row.className = 'model-selected-part';
            row.appendChild(createImage(part.image, part.title || components[key], 'model-selected-part-image'));
            const details = document.createElement('div');
            details.className = 'model-selected-part-details';
            const name = document.createElement('span');
            name.textContent = components[key] || key;
            const product = document.createElement('small');
            product.textContent = part.title || 'Selected listing';
            const brand = document.createElement('small');
            brand.textContent = part.brand ? `Brand: ${part.brand}` : 'Brand not provided';
            const price = document.createElement('strong');
            price.textContent = listedPrice(part);
            details.append(name, product, brand, price);
            const currentParts = { ...draft };
            delete currentParts[key];
            const selectedFit = checkCompatibility(part, key, currentParts);
            const fit = document.createElement('small');
            fit.className = part.forced_incompatible || selectedFit.warnings.length
                ? 'selected-part-warning'
                : selectedFit.unverified
                    ? 'review-fit-note'
                    : 'selected-part-fit';
            fit.textContent = part.forced_incompatible || selectedFit.warnings.length
                ? 'Fit warning — review'
                : selectedFit.unverified
                    ? 'Fit specifications unverified'
                    : 'No known fit conflicts';
            details.appendChild(fit);
            if (!allowed.has(key)) {
                const note = document.createElement('small');
                note.className = 'selected-part-warning';
                note.textContent = 'Not usually used for this bicycle type';
                details.appendChild(note);
            }
            const actions = document.createElement('div');
            actions.className = 'selected-part-actions';
            const replace = document.createElement('button');
            replace.type = 'button';
            replace.className = 'selected-part-replace';
            replace.textContent = 'Replace';
            replace.addEventListener('click', () => selectComponent(key));
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'selected-part-remove';
            remove.textContent = 'Remove';
            remove.title = `Remove ${components[key] || key}`;
            remove.addEventListener('click', () => {
                delete draft[key];
                updateSummary();
                saveDraftLocally();
            });
            actions.append(replace, remove);
            row.append(details, actions);
            list.appendChild(row);
        });
        const model = $('interactiveBikeSvg');
        const highlightedModelKeys = new Set(componentModelKeys[previewedComponentKey] || []);
        model.querySelectorAll('g[data-component]').forEach(node => {
            const key = node.dataset.component;
            setElementVisible(node, allowed.has(key));
            node.classList.toggle('is-selected', Boolean(draft[key]));
            node.classList.toggle('is-previewed', highlightedModelKeys.has(key));
        });
        const wheelGuides = model.querySelector('.bike-wheel-guides');
        if (wheelGuides) setElementVisible(wheelGuides, !draft.front_tire || !draft.rear_tire);
        updateAssemblyStageUI();
        if (searchProducts.length) renderSearchProducts();
    }
    async function checkMarketplaceStatus() {
        const note = $('marketplaceConnectionNote');
        if (!note) return;
        try {
            const response = await fetch('../api/marketplace_status.php', {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            note.textContent = data.message || 'Marketplace status is unavailable.';
            note.classList.toggle('is-ready', Boolean(data.configured));
            note.classList.toggle('is-offline', !data.configured);
        } catch (_) {
            note.textContent = 'Could not check the marketplace connection status.';
            note.classList.add('is-offline');
        }
    }
    function setPriceFilterOpen(open) {
        const panel = $('filterPanel');
        if (panel) panel.hidden = !open;
        const toggle = $('filterToggle');
        if (toggle) {
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-pressed', String(open));
        }
    }
    function readPriceFilter() {
        const min = Number($('budgetMin').value);
        const max = Number($('budgetMax').value);
        return {
            min: Number.isFinite(min) && min > 0 ? min : 0,
            max: Number.isFinite(max) && max > 0 ? max : 0
        };
    }
    function updatePriceFilterState() {
        const { min, max } = readPriceFilter();
        const toggle = $('filterToggle');
        if (toggle) toggle.classList.toggle('is-active', min > 0 || max > 0 || $('productBrand').value.trim() !== '');
        const clear = $('clearPriceFilter');
        if (clear) clear.disabled = min <= 0 && max <= 0 && $('productBrand').value.trim() === '';
        const apply = $('applyPriceFilter');
        if (apply) apply.disabled = min > max;
    }
    function updateBrandFilterButtons() {
        const selectedBrand = $('productBrand').value.trim().toLowerCase();
        document.querySelectorAll('[data-brand-filter]').forEach(button => {
            const active = String(button.dataset.brandFilter || '').toLowerCase() === selectedBrand;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', String(active));
        });
    }
    function setCustomizerOpen(open) {
        const panel = $('componentCustomizerPanel');
        const toggle = $('customizerDrawerToggle');
        if (panel) panel.classList.toggle('is-open', open);
        if (toggle) toggle.setAttribute('aria-expanded', String(open));
    }
    function prepareComponentSearch(key) {
        if (!components[key] || !allowedComponents().includes(key)) return false;
        searchRequestId += 1;
        isLoadingMore = false;
        const searchButton = $('builderSearchForm').querySelector('button[type="submit"]');
        searchButton.disabled = false;
        searchButton.removeAttribute('aria-busy');
        const loadMoreButton = $('loadMoreResults');
        loadMoreButton.disabled = false;
        loadMoreButton.textContent = 'Load More Results';
        activeComponent = key;
        pendingProduct = null;
        budgetOverrideConfirmed = false;
        compatibilityOverrideConfirmed = false;
        compatibilityResult = null;
        compatibilityFilters = {};
        showAllResults = false;
        comparisonProducts = [];
        searchPage = 1;
        searchParams = null;
        searchProducts = [];
        setText('searchComponentTitle', components[key]);
        setText('searchSelectedComponent', components[key]);
        setText('customizerToggleTitle', components[key] + ' options');
        const customizerDescription = $('customizerDescription');
        const description = componentDescriptions[key] || '';
        if (customizerDescription) {
            customizerDescription.textContent = description;
            customizerDescription.hidden = description === '';
        }
        $('productKeyword').value = '';
        $('productBrand').value = '';
        updateBrandFilterButtons();
        $('showAllSizesAnyway').checked = false;
        $('compatibilityFilterBanner').hidden = true;
        $('builderMessage').textContent = '';
        $('builderResults').replaceChildren();
        previewedComponentKey = key;
        renderProductComparison();
        return true;
    }
    function selectComponent(key) {
        if (!components[key] || !allowedComponents().includes(key)) return;
        const stages = allowedAssemblyStages();
        const currentStageIndex = stages.findIndex(stage => stage.id === assemblyStageId);
        const componentStageIndex = stages.findIndex(stage => stage.components.includes(key));
        if (currentStageIndex < 0 || componentStageIndex < 0) return;
        if (componentStageIndex > currentStageIndex) {
            const targetComplete = isAssemblyStageComplete(stages[componentStageIndex], stages);
            const currentComplete = isAssemblyStageComplete(stages[currentStageIndex], stages);
            if (!targetComplete && (componentStageIndex !== currentStageIndex + 1 || !currentComplete)) {
                setText('modelMessage', 'Complete the required components in ' + stages[currentStageIndex].label +
                    ' before moving on. Previously completed components remain available.');
                return;
            }
        }
        if (!prepareComponentSearch(key)) {
            return;
        }
        assemblyStageId = stages[componentStageIndex].id;
        updateSummary();
        saveDraftLocally();
        setCustomizerOpen(true);
        searchMarketplace(false);
    }
    function matchesBrand(product, brand) {
        if (!brand) return true;
        const wanted = brand.toLowerCase();
        return String(product.brand || '').toLowerCase().includes(wanted) ||
            String(product.title || '').toLowerCase().includes(wanted);
    }
    function sortProducts(products) {
        return [...products].sort((a, b) => productRecommendationScore(b) - productRecommendationScore(a));
    }
    function productRecommendationScore(product) {
        const current = { ...draft };
        delete current[activeComponent];
        const result = checkCompatibility(product, activeComponent, current);
        const state = productBudgetState(product).state;
        let score = 0;
        if (!result.warnings.length && !result.unverified) score += 4;
        if (!result.warnings.length) score += 2;
        if (state === 'within') score += 2;
        if (state === 'unknown' || state === 'unset') score += 1;
        if (state === 'over') score -= 2;
        if (result.warnings.length) score -= 3;
        if (Number(product.price || 0) > 0) score += 1;
        return score + Number(product.rating || 0) / 5;
    }
    function compatibilityStateFor(product) {
        const current = { ...draft };
        delete current[activeComponent];
        const result = checkCompatibility(product, activeComponent, current);
        if (result.warnings.length) return 'incompatible';
        if (result.unverified || product.forced_incompatible) return 'requires_attention';
        return 'compatible';
    }
    function productsWithinCompatibilityFilter(products) {
        const compatibilityFilterElement = $('compatibilityFitFilter');
        const filter = compatibilityFilterElement ? compatibilityFilterElement.value : 'all';
        if (filter === 'all') return products;
        return products.filter(product => compatibilityStateFor(product) === filter);
    }
    function createImage(url, alt, className = '') {
        const frame = document.createElement('div');
        frame.className = 'builder-product-image-frame';
        if (className) frame.classList.add(className);
        const imageUrl = safeUrl(url);
        if (!imageUrl) {
            frame.classList.add('is-placeholder');
            frame.textContent = 'Image unavailable';
            return frame;
        }
        const image = document.createElement('img');
        image.src = imageUrl;
        image.alt = alt;
        image.loading = 'lazy';
        image.decoding = 'async';
        image.referrerPolicy = 'no-referrer';
        image.addEventListener('error', () => {
            frame.classList.add('is-placeholder');
            frame.replaceChildren();
            frame.textContent = 'Image unavailable';
        }, { once: true });
        frame.appendChild(image);
        return frame;
    }
    function productFitSummary(product) {
        const current = { ...draft };
        delete current[activeComponent];
        const result = checkCompatibility(product, activeComponent, current);
        const metadata = jsonCompatibility(product);
        const fit = document.createElement('div');
        fit.className = 'builder-product-fit-note catalog-product-fit';
        const heading = document.createElement('strong');
        heading.textContent = result.warnings.length
            ? 'Fit warning'
            : result.unverified
                ? 'Fit not verified'
                : 'No known fit conflicts';
        fit.classList.add(result.warnings.length ? 'has-warning' : result.unverified ? 'needs-review' : 'is-compatible');
        const note = document.createElement('p');
        note.textContent = result.warnings.length
            ? result.warnings[0].message
            : result.unverified
                ? 'Compare the listed specifications with your selected parts before adding.'
                : 'Available specifications match the selected parts.';
        fit.append(heading, note);
        const specificationLabels = {
            wheel_size: 'Wheel size',
            tire_width_mm: 'Tire width',
            max_tire_width_mm: 'Max tire width',
            brake_mount: 'Brake mount',
            axle_type: 'Axle',
            hub_spacing: 'Hub spacing',
            speed_count: 'Speeds',
            freehub_type: 'Freehub',
            bottom_bracket_type: 'Bottom bracket',
            seatpost_diameter: 'Seatpost diameter',
            seat_tube_diameter: 'Seat tube diameter',
            clamp_diameter: 'Clamp diameter'
        };
        const specifications = Object.keys(specificationLabels)
            .filter(field => metadata[field] !== undefined && metadata[field] !== null && metadata[field] !== '')
            .slice(0, 4)
            .map(field => `${specificationLabels[field]}: ${field === 'wheel_size' && metadata.wheel_size_label
                ? metadata.wheel_size_label
                : `${metadata[field]}${field.indexOf('_mm') !== -1 ? ' mm' : ''}`}`);
        if (specifications.length) {
            const details = document.createElement('small');
            details.textContent = specifications.join(' · ');
            fit.appendChild(details);
        }
        return fit;
    }
    function productBudgetSummary(product) {
        const state = productBudgetState(product);
        const note = document.createElement('p');
        note.className = `product-budget-fit-state catalog-product-budget is-${state.state}`;
        if (state.state === 'unset') {
            note.textContent = 'Set a budget to check fit';
        } else if (state.state === 'unknown') {
            note.textContent = 'Price unavailable — budget fit unknown';
        } else if (state.state === 'over') {
            note.textContent = `Exceeds remaining by ${money(state.overage)}`;
        } else {
            note.textContent = 'Fits your remaining budget';
        }
        return note;
    }
    function productComparisonKey(product) {
        return [product.item_id || '', product.sku_id || '', product.url || '', product.title || '', product.price || ''].join('::');
    }
    function toggleProductComparison(product) {
        const key = productComparisonKey(product);
        const existingIndex = comparisonProducts.findIndex(item => productComparisonKey(item) === key);
        if (existingIndex >= 0) {
            comparisonProducts.splice(existingIndex, 1);
        } else if (comparisonProducts.length >= 3) {
            setText('builderMessage', 'Compare up to three listings at a time.');
            return;
        } else {
            comparisonProducts.push(product);
        }
        renderSearchProducts();
    }
    function renderProductComparison() {
        const container = $('productComparison');
        if (!container) return;
        container.replaceChildren();
        container.hidden = comparisonProducts.length === 0;
        if (!comparisonProducts.length) return;

        const heading = document.createElement('div');
        heading.className = 'product-comparison-heading';
        const title = document.createElement('h3');
        title.textContent = `Compare listings (${comparisonProducts.length}/3)`;
        const clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'builder-secondary-button';
        clear.textContent = 'Clear comparison';
        clear.addEventListener('click', () => {
            comparisonProducts = [];
            renderSearchProducts();
        });
        heading.append(title, clear);

        const table = document.createElement('table');
        const header = document.createElement('thead');
        const headerRow = document.createElement('tr');
        const labelHeader = document.createElement('th');
        labelHeader.scope = 'col';
        labelHeader.textContent = 'Detail';
        headerRow.appendChild(labelHeader);
        comparisonProducts.forEach(product => {
            const cell = document.createElement('th');
            cell.scope = 'col';
            const productTitle = document.createElement('strong');
            productTitle.textContent = product.title || 'Unnamed listing';
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'comparison-remove';
            remove.textContent = 'Remove';
            remove.addEventListener('click', () => toggleProductComparison(product));
            cell.append(productTitle, remove);
            headerRow.appendChild(cell);
        });
        header.appendChild(headerRow);
        table.appendChild(header);

        const specificationLabels = {
            wheel_size: 'Wheel size',
            tire_width_mm: 'Tire width',
            max_tire_width_mm: 'Max tire width',
            brake_mount: 'Brake mount',
            axle_type: 'Axle',
            hub_spacing: 'Hub spacing',
            speed_count: 'Speeds',
            freehub_type: 'Freehub',
            bottom_bracket_type: 'Bottom bracket',
            seatpost_diameter: 'Seatpost diameter',
            seat_tube_diameter: 'Seat tube diameter',
            clamp_diameter: 'Clamp diameter'
        };
        const specFields = Object.keys(specificationLabels).filter(field =>
            comparisonProducts.some(product => {
                const value = meta(product, field);
                return value !== null;
            })
        );
        const rows = [
            ['Brand', product => product.brand || 'Not listed'],
            ['Price', product => listedPrice(product)],
            ['Compatibility', product => {
                const result = checkCompatibility(product, activeComponent, { ...draft, [activeComponent]: undefined });
                if (result.warnings.length) return 'Requires attention: ' + result.warnings[0].message;
                return result.unverified ? 'Specifications unavailable' : 'No known fit conflict';
            }],
            ...specFields.map(field => [specificationLabels[field], product => {
                const value = meta(product, field);
                if (value === null) return 'Not listed';
                if (field === 'wheel_size' && jsonCompatibility(product).wheel_size_label) {
                    return jsonCompatibility(product).wheel_size_label;
                }
                return String(value) + (field.indexOf('_mm') !== -1 ? ' mm' : '');
            }])
        ];
        const body = document.createElement('tbody');
        rows.forEach(([label, valueForProduct]) => {
            const row = document.createElement('tr');
            const labelCell = document.createElement('th');
            labelCell.scope = 'row';
            labelCell.textContent = label;
            row.appendChild(labelCell);
            comparisonProducts.forEach(product => {
                const valueCell = document.createElement('td');
                valueCell.textContent = valueForProduct(product);
                row.appendChild(valueCell);
            });
            body.appendChild(row);
        });
        table.appendChild(body);
        container.append(heading, table);
    }
    function createProductCard(product) {
        const card = document.createElement('article');
        card.className = 'builder-product-card live-product-card catalog-product-card';
        const image = createImage(product.image, product.title || 'Bicycle component', 'catalog-product-image');
        const compatibility = productFitSummary(product);
        const budgetState = productBudgetState(product);
        if (compatibility.classList.contains('is-compatible') && budgetState.state === 'within') {
            const recommendation = document.createElement('span');
            recommendation.className = 'catalog-product-recommendation';
            recommendation.textContent = 'Recommended';
            image.appendChild(recommendation);
        }
        card.appendChild(image);
        const details = document.createElement('div');
        details.className = 'live-product-details catalog-product-details';
        const title = document.createElement('h3');
        title.textContent = product.title || 'Unnamed product';
        const price = document.createElement('strong');
        price.className = 'live-product-price catalog-product-price';
        price.textContent = listedPrice(product);
        const budgetStatus = productBudgetSummary(product);
        const brand = document.createElement('p');
        brand.className = 'catalog-product-brand';
        brand.textContent = product.brand && product.brand !== 'No Brand'
            ? `Brand: ${product.brand}`
            : 'Brand not provided';
        details.append(title, brand, compatibility, price, budgetStatus);

        const extra = document.createElement('details');
        extra.className = 'catalog-product-extra';
        const extraSummary = document.createElement('summary');
        extraSummary.textContent = 'Seller & listing details';
        extra.appendChild(extraSummary);
        const marketplace = document.createElement('p');
        marketplace.textContent = `Marketplace: ${product.source || 'SearchApi'}`;
        const seller = document.createElement('p');
        seller.textContent = `Seller: ${product.seller_name || 'Marketplace seller'}`;
        extra.append(marketplace, seller);
        if (Number(product.rating || 0) > 0) {
            const rating = document.createElement('p');
            rating.textContent = `Rating: ${Number(product.rating).toFixed(1)} / 5${product.review_count ? ` · ${product.review_count} review(s)` : ''}`;
            extra.appendChild(rating);
        }
        const linkUrl = safeUrl(product.url);
        if (linkUrl) {
            const link = document.createElement('a');
            link.href = linkUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = 'View original listing';
            link.className = 'live-product-link';
            extra.appendChild(link);
        }
        details.appendChild(extra);
        const actions = document.createElement('div');
        actions.className = 'catalog-product-actions';
        const choose = document.createElement('button');
        choose.type = 'button';
        choose.className = 'builder-primary-button';
        choose.textContent = draft[activeComponent] ? 'Replace' : 'Select';
        choose.addEventListener('click', () => chooseProduct(product));
        actions.appendChild(choose);
        const compare = document.createElement('button');
        compare.type = 'button';
        compare.className = 'builder-secondary-button product-compare-toggle';
        const compared = comparisonProducts.some(item => productComparisonKey(item) === productComparisonKey(product));
        compare.textContent = compared ? 'Remove from Compare' : 'Compare';
        compare.setAttribute('aria-pressed', String(compared));
        compare.addEventListener('click', () => toggleProductComparison(product));
        actions.appendChild(compare);
        details.appendChild(actions);
        card.appendChild(details);
        return card;
    }
    function renderSearchProducts() {
        const resultList = $('builderResults');
        resultList.replaceChildren();
        const visibleProducts = productsWithinCompatibilityFilter(searchProducts);
        sortProducts(visibleProducts).forEach(product => {
            resultList.appendChild(createProductCard(product));
        });
        const resultsCount = $('builderResultsCount');
        if (resultsCount) {
            const total = searchProducts.length;
            const shown = visibleProducts.length;
            resultsCount.hidden = total === 0;
            resultsCount.textContent = shown === total
                ? `${total} result${total === 1 ? '' : 's'}`
                : `${shown} of ${total} result${total === 1 ? '' : 's'}`;
        }
        renderProductComparison();
    }
    async function searchMarketplace(append = false) {
        if (!activeComponent) {
            $('builderMessage').textContent = 'Choose a component in Build before searching for its parts.';
            return;
        }
        if (append && isLoadingMore) return;
        const extra = $('productKeyword').value.trim();
        const brand = $('productBrand').value.trim();
        const priceFilter = readPriceFilter();
        if (priceFilter.min > 0 && priceFilter.max > 0 && priceFilter.min > priceFilter.max) {
            $('builderMessage').textContent = 'Minimum price cannot be greater than maximum price.';
            $('budgetMax').focus();
            return;
        }
        const requestId = ++searchRequestId;
        if (!append) {
            isLoadingMore = false;
            const query = ['bicycle', bikeType(), components[activeComponent], extra, brand].filter(Boolean).join(' ');
            searchParams = new URLSearchParams({ q: query });
            searchParams.set('provider', 'searchapi');
            searchParams.set('country_code', 'PH');
            if (brand) searchParams.set('brand', brand);
            if (priceFilter.max > 0) searchParams.set('max_budget', String(priceFilter.max));
            appliedPriceMin = priceFilter.min;
            searchPage = 1;
            searchProducts = [];
            $('builderResults').replaceChildren();
        }
        const params = new URLSearchParams(searchParams || '');
        params.set('page', String(append ? searchPage + 1 : 1));
        const searchButton = $('builderSearchForm').querySelector('button[type="submit"]');
        const loadMoreButton = $('loadMoreResults');
        if (append) {
            isLoadingMore = true;
            loadMoreButton.disabled = true;
            loadMoreButton.textContent = 'Loading...';
        } else {
            searchButton.disabled = true;
            searchButton.setAttribute('aria-busy', 'true');
            $('builderMessage').textContent = 'Searching marketplace listings...';
        }
        try {
            const response = await fetch(`../api/marketplace_search.php?${params.toString()}`, {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (requestId !== searchRequestId) return;
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Marketplace search failed.');
            }
            const warnings = Array.isArray(data.warnings)
                ? data.warnings.filter(warning => typeof warning === 'string')
                : [];
            const warningText = warnings.length ? ` ${warnings.join(' ')}` : '';
            let products = Array.isArray(data.products) ? data.products : [];
            const brandValue = searchParams?.get('brand') || '';
            const budgetLimit = Number(searchParams?.get('max_budget') || 0);
            if (brandValue) products = products.filter(product => matchesBrand(product, brandValue));
            if (budgetLimit > 0 || appliedPriceMin > 0) {
                products = products.filter(product => {
                    const price = Number(product.price || 0);
                    if (!(price > 0)) return false;
                    if (appliedPriceMin > 0 && price < appliedPriceMin) return false;
                    if (budgetLimit > 0 && price > budgetLimit) return false;
                    return true;
                });
            }
            if (Object.keys(compatibilityFilters).length && !showAllResults) {
                const tagged = products.filter(product => Object.keys(jsonCompatibility(product)).length > 0);
                if (tagged.length) {
                    products = products.filter(product => {
                        const metadata = jsonCompatibility(product);
                        return Object.entries(compatibilityFilters).every(([field, value]) => {
                            if (field === 'max_tire_width_mm') {
                                return !metadata.tire_width_mm || Number(metadata.tire_width_mm) <= Number(value);
                            }
                            return metadata[field] == null ||
                                String(metadata[field]).toLowerCase() === String(value).toLowerCase();
                        });
                    });
                }
            }
            searchProducts = append ? searchProducts.concat(products) : products;
            searchPage = Number(data.page || params.get('page') || 1);
            renderSearchProducts();
            if (!searchProducts.length) {
                $('builderMessage').textContent = `No matching listings found. Try a different keyword, brand, or price range.${warningText}`;
                loadMoreButton.hidden = true;
            } else if (append && products.length === 0) {
                $('builderMessage').textContent = `No more listings were returned. ${searchProducts.length} listing(s) are shown.${warningText}`;
                loadMoreButton.hidden = true;
            } else {
                $('builderMessage').textContent = `${searchProducts.length} listing(s) loaded. Prices are shown in PHP; foreign-currency listings use the latest available rate. Shipping and import costs may differ.${warningText}`;
                loadMoreButton.hidden = products.length === 0;
            }
        } catch (error) {
            if (requestId === searchRequestId) {
                console.error(error);
                $('builderMessage').textContent = error.message || 'Unable to connect to the marketplace.';
                if (!append) loadMoreButton.hidden = true;
            }
        } finally {
            if (requestId === searchRequestId) {
                searchButton.disabled = false;
                searchButton.removeAttribute('aria-busy');
                isLoadingMore = false;
                loadMoreButton.disabled = false;
                loadMoreButton.textContent = 'Load More Results';
            }
        }
    }
    function chooseProduct(product) {
        pendingProduct = { ...product };
        budgetOverrideConfirmed = false;
        compatibilityOverrideConfirmed = false;
        const current = { ...draft };
        delete current[activeComponent];
        compatibilityResult = checkCompatibility(product, activeComponent, current);
        renderConfirmation();
        const dialog = $('productConfirmDialog');
        dialog.hidden = false;
        document.body.classList.add('builder-confirm-open');
        $('cancelProductSelection').focus();
    }
    function closeProductConfirmation() {
        const dialog = $('productConfirmDialog');
        if (dialog) dialog.hidden = true;
        document.body.classList.remove('builder-confirm-open');
    }
    function clearPendingProduct() {
        pendingProduct = null;
        compatibilityResult = null;
        budgetOverrideConfirmed = false;
        compatibilityOverrideConfirmed = false;
    }
    function renderConfirmation() {
        const card = $('confirmProductCard');
        card.replaceChildren();
        const warning = $('compatibilityWarning');
        const budgetWarning = $('budgetConfirmationWarning');
        const budgetContinueButton = $('budgetContinueAnyway');
        const budgetChooseAnother = $('budgetChooseAnother');
        const compatibilityGateMessage = $('compatibilityBudgetGateMessage');
        const addButton = $('confirmAddProduct');
        const cancelButton = $('cancelProductSelection');
        if (!pendingProduct) {
            card.textContent = 'No part is awaiting confirmation. Choose a component and listing first.';
            warning.hidden = true;
            budgetWarning.hidden = true;
            budgetContinueButton.hidden = true;
            budgetChooseAnother.hidden = true;
            compatibilityGateMessage.hidden = true;
            addButton.hidden = true;
            cancelButton.textContent = 'Back to Find Parts';
            return;
        }
        const budgetState = productBudgetState(pendingProduct);
        const overBudget = budgetState.state === 'over';
        cancelButton.textContent = overBudget ? 'Cancel Selection' : 'Cancel';
        addButton.textContent = draft[activeComponent] ? 'Replace Selected Part' : 'Add to My Bike';
        const image = createImage(pendingProduct.image, pendingProduct.title || 'Selected product', 'builder-confirm-image');
        if (image) card.appendChild(image);
        const details = document.createElement('div');
        const title = document.createElement('h3');
        title.textContent = pendingProduct.title || 'Unnamed product';
        const price = document.createElement('strong');
        price.className = 'live-product-price';
        price.textContent = listedPrice(pendingProduct);
        const component = document.createElement('p');
        component.textContent = `Component: ${components[activeComponent]}`;
        const seller = document.createElement('p');
        seller.textContent = `Seller: ${pendingProduct.seller_name || 'Marketplace seller'}`;
        details.append(title, price, component, seller);
        card.appendChild(details);
        const list = $('compatibilityWarningList');
        const warnings = compatibilityResult.warnings || [];
        list.replaceChildren();
        warnings.forEach(item => {
            const li = document.createElement('li');
            li.textContent = item.message;
            list.appendChild(li);
        });
        warning.hidden = warnings.length === 0;
        budgetWarning.hidden = !overBudget;
        budgetContinueButton.hidden = !overBudget;
        budgetChooseAnother.hidden = !overBudget;
        if (overBudget) {
            setText('budgetConfirmationMessage',
                `This part costs ${money(budgetState.price)} and exceeds your remaining budget of ${money(budgetState.remaining)} by ${money(budgetState.overage)}.`);
        }
        compatibilityGateMessage.hidden = !(budgetOverrideConfirmed || compatibilityOverrideConfirmed);
        if (budgetOverrideConfirmed && warnings.length && !compatibilityOverrideConfirmed) {
            compatibilityGateMessage.textContent = 'Budget override confirmed. Use "Add Anyway" above to also accept this fit warning.';
        } else if (compatibilityOverrideConfirmed && overBudget && !budgetOverrideConfirmed) {
            compatibilityGateMessage.textContent = 'Fit warning acknowledged. Confirm the budget warning above to continue.';
        }
        addButton.hidden = warnings.length > 0 || overBudget;
    }
    function addPendingProduct(force = false) {
        if (!pendingProduct || !activeComponent) return;
        const overBudget = productBudgetState(pendingProduct).state === 'over';
        if ((overBudget && !budgetOverrideConfirmed) || (compatibilityResult.warnings.length && !force)) return;
        const status = compatibilityResult.warnings.length
            ? 'incompatible'
            : compatibilityResult.unverified
                ? 'needs_review'
                : 'compatible';
        draft[activeComponent] = {
            ...pendingProduct,
            component_key: activeComponent,
            component_label: components[activeComponent],
            title: pendingProduct.title || 'Unnamed product',
            price: Number(pendingProduct.price || 0),
            image: pendingProduct.image || '',
            url: pendingProduct.url || '',
            brand: pendingProduct.brand || '',
            source: pendingProduct.source || 'SearchApi',
            item_id: pendingProduct.item_id || '',
            sku_id: pendingProduct.sku_id || '',
            compatibility: jsonCompatibility(pendingProduct),
            compatibility_status: status,
            forced_incompatible: Boolean(force && status === 'incompatible')
        };
        pendingProduct = null;
        compatibilityResult = null;
        budgetOverrideConfirmed = false;
        compatibilityOverrideConfirmed = false;
        closeProductConfirmation();
        updateSummary();
        saveDraftLocally();
        setText('modelMessage', `${components[activeComponent]} added to your bicycle plan.`);
    }
    function renderReview() {
        const entries = Object.entries(draft);
        const total = totalCost();
        const budget = budgetValue();
        const remaining = budget - total;
        setText('reviewBikeType', bikeType() || 'Not selected');
        setText('reviewBudget', budget ? money(budget) : 'No plan budget set');
        setText('reviewTotal', money(total));
        setText('reviewRemaining', budget ? money(remaining) : 'Not applicable');
        setText('reviewPartCount', `${entries.length} part(s) selected`);
        const list = $('reviewPartsList');
        list.replaceChildren();
        if (!entries.length) {
            const empty = document.createElement('p');
            empty.className = 'builder-empty-note';
            empty.textContent = 'No parts selected. You can save the plan and continue editing later.';
            list.appendChild(empty);
        }
        entries.forEach(([key, part]) => {
            const row = document.createElement('article');
            row.className = 'builder-review-part';
            const image = createImage(part.image, part.title || components[key], 'builder-review-image');
            if (image) row.appendChild(image);
            const details = document.createElement('div');
            details.className = 'builder-review-part-details';
            const label = document.createElement('strong');
            label.textContent = components[key] || key;
            const title = document.createElement('span');
            title.textContent = part.title || 'Unnamed product';
            const price = document.createElement('b');
            price.textContent = listedPrice(part);
            details.append(label, title, price);
            const currentParts = { ...draft };
            delete currentParts[key];
            const fitResult = checkCompatibility(part, key, currentParts);
            if (part.forced_incompatible || part.compatibility_status === 'incompatible' || fitResult.warnings.length) {
                const note = document.createElement('small');
                note.className = 'review-fit-warning';
                note.textContent = `Fit needs attention — ${fitResult.warnings[0]?.message || 'this part was added with a compatibility warning.'}`;
                details.appendChild(note);
            } else if (part.compatibility_status === 'needs_review' || fitResult.unverified) {
                const note = document.createElement('small');
                note.className = 'review-fit-note';
                note.textContent = 'Specifications not verified; check the listing before purchase.';
                details.appendChild(note);
            }
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'review-remove-button';
            remove.textContent = 'Remove';
            remove.addEventListener('click', () => {
                delete draft[key];
                updateSummary();
                saveDraftLocally();
                renderReview();
            });
            row.append(details, remove);
            list.appendChild(row);
        });
        const message = $('reviewBudgetMessage');
        message.classList.remove('over-budget');
        const unknownPriceCount = entries.filter(([, part]) => {
            const price = Number(part.price);
            return !Number.isFinite(price) || price <= 0;
        }).length;
        const priceNote = unknownPriceCount
            ? ` ${unknownPriceCount} selected part${unknownPriceCount === 1 ? ' has' : 's have'} no listed price, so the total may be incomplete.`
            : '';
        if (!budget) {
            message.textContent = 'No plan budget was entered. You can still save this plan.' + priceNote;
        } else if (remaining < 0) {
            message.textContent = `Your selected parts are ${money(Math.abs(remaining))} over the plan budget.${priceNote}`;
            message.classList.add('over-budget');
        } else {
            message.textContent = `You are ${money(remaining)} below the plan budget.${priceNote}`;
        }
        renderSaveSummary();
    }
    function renderSaveSummary() {
        const type = bikeType();
        const brand = $('bikeBrand') ? $('bikeBrand').value.trim() : '';
        const model = $('bikeModel') ? $('bikeModel').value.trim() : '';
        const partCount = Object.keys(draft).length;
        setText('saveBicycleName', ($('bicycleName') ? $('bicycleName').value.trim() : '') || `My ${type || 'Bicycle'}`);
        setText('saveBuildName', ($('buildName') ? $('buildName').value.trim() : '') || `${type || 'Bicycle'} Build`);
        setText('saveBikeType', type || 'Not selected');
        setText('finalBikeTypeChip', type || 'Bicycle');
        setText('finalBikeBrandModel', [brand, model].filter(Boolean).join(' · ') || 'Not provided');
        setText('savePartCount', `${partCount} part${partCount === 1 ? '' : 's'}`);
        setText('saveBuildTotal', money(totalCost()));
    }
    const finalSpecificationLabels = {
        wheel_size: 'Wheel size',
        tire_width_mm: 'Tire width',
        max_tire_width_mm: 'Max tire width',
        brake_mount: 'Brake mount',
        axle_type: 'Axle',
        hub_spacing: 'Hub spacing',
        speed_count: 'Speeds',
        freehub_type: 'Freehub',
        bottom_bracket_type: 'Bottom bracket',
        seatpost_diameter: 'Seatpost diameter',
        seat_tube_diameter: 'Seat tube diameter',
        clamp_diameter: 'Clamp diameter'
    };
    function finalPartBrand(part) {
        const brand = part && typeof part.brand === 'string' ? part.brand.trim() : '';
        return brand && brand.toLowerCase() !== 'no brand' ? brand : 'Brand not provided';
    }
    function finalPartSpecList(part) {
        const metadata = jsonCompatibility(part);
        return Object.keys(finalSpecificationLabels)
            .filter(field => metadata[field] !== undefined && metadata[field] !== null && metadata[field] !== '')
            .slice(0, 4)
            .map(field => {
                let value = metadata[field];
                if (Array.isArray(value)) value = value.join(', ');
                if (typeof value === 'object' && value !== null) return '';
                let text = String(value);
                if (field === 'wheel_size' && metadata.wheel_size_label) {
                    text = String(metadata.wheel_size_label);
                } else if (field === 'speed_count') {
                    text += '-speed';
                } else if (field.indexOf('_mm') !== -1 || ['hub_spacing', 'seatpost_diameter', 'seat_tube_diameter', 'clamp_diameter'].includes(field)) {
                    text += ' mm';
                }
                return text ? `${finalSpecificationLabels[field]}: ${text}` : '';
            })
            .filter(Boolean);
    }
    function selectedPartCompatibility(key, part) {
        const others = { ...draft };
        delete others[key];
        const result = checkCompatibility(part, key, others);
        const metadata = jsonCompatibility(part);
        const warnings = result.warnings || [];
        const stored = String(part.compatibility_status || '');
        if (part.forced_incompatible || stored === 'incompatible' || warnings.length) {
            return {
                state: 'incompatible',
                label: part.forced_incompatible ? 'Fit review' : 'Fit mismatch',
                detail: warnings[0]?.message || 'This part was added with a fit warning. Confirm the fit before buying.',
                warnings
            };
        }
        if (stored === 'needs_review' || result.unverified || Object.keys(metadata).length === 0) {
            return {
                state: 'unverified',
                label: 'Unverified',
                detail: 'The listing does not include enough specifications to verify fit. Confirm the fit before buying.',
                warnings: []
            };
        }
        return {
            state: 'compatible',
            label: 'Compatible',
            detail: 'Available specifications match the selected parts.',
            warnings: []
        };
    }
    function finalCompatibilitySummary(results) {
        if (!results.length) return 'No parts selected';
        const mismatches = results.filter(item => item.state === 'incompatible').length;
        const unverified = results.filter(item => item.state === 'unverified').length;
        if (mismatches) return `${mismatches} fit warning${mismatches === 1 ? '' : 's'}`;
        if (unverified) return `${unverified} to verify`;
        return 'All checked parts match';
    }
    function finalCompatibilityOverview(results) {
        if (!results.length) return 'No parts selected';
        const compatible = results.filter(item => item.state === 'compatible').length;
        const unverified = results.filter(item => item.state === 'unverified').length;
        const mismatches = results.filter(item => item.state === 'incompatible').length;
        const parts = [];
        if (compatible) parts.push(`${compatible} compatible`);
        if (unverified) parts.push(`${unverified} to verify`);
        if (mismatches) parts.push(`${mismatches} fit warning${mismatches === 1 ? '' : 's'}`);
        return parts.join(' · ');
    }
    function createFinalStatusChip(state, label) {
        const chip = document.createElement('span');
        chip.className = `final-status-chip is-${state}`;
        chip.textContent = label;
        return chip;
    }
    function createFinalPartRow(key, part, compatibility) {
        const row = document.createElement('article');
        row.className = 'final-part';
        const image = createImage(part.image, part.title || components[key] || 'Selected part', 'final-part-image');
        row.appendChild(image);
        const details = document.createElement('div');
        details.className = 'final-part-details';
        const head = document.createElement('div');
        head.className = 'final-part-head';
        const titleWrap = document.createElement('div');
        titleWrap.className = 'final-part-title-wrap';
        const category = document.createElement('p');
        category.className = 'final-part-category';
        category.textContent = components[key] || key;
        const title = document.createElement('h4');
        title.textContent = part.title || 'Unnamed product';
        titleWrap.append(category, title);
        head.append(titleWrap, createFinalStatusChip(compatibility.state, compatibility.label));
        details.appendChild(head);
        const meta = document.createElement('p');
        meta.className = 'final-part-meta';
        meta.textContent = `${finalPartBrand(part)} · ${part.source || 'Marketplace'}`;
        details.appendChild(meta);
        const specs = finalPartSpecList(part);
        const specsLine = document.createElement('p');
        specsLine.className = 'final-part-specs';
        specsLine.textContent = specs.length ? specs.join(' · ') : 'Specifications not listed';
        details.appendChild(specsLine);
        const foot = document.createElement('div');
        foot.className = 'final-part-foot';
        const price = document.createElement('strong');
        price.className = 'final-part-price';
        price.textContent = listedPrice(part);
        foot.appendChild(price);
        const linkUrl = safeUrl(part.url);
        if (linkUrl) {
            const link = document.createElement('a');
            link.href = linkUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.className = 'final-part-link';
            link.textContent = 'View listing ↗';
            foot.appendChild(link);
        }
        details.appendChild(foot);
        if (compatibility.state !== 'compatible') {
            const note = document.createElement('p');
            note.className = `final-part-note is-${compatibility.state}`;
            note.textContent = compatibility.detail;
            details.appendChild(note);
        }
        row.appendChild(details);
        return row;
    }
    function createMissingFinalPartRow(key, required) {
        const row = document.createElement('article');
        row.className = 'final-part final-part--missing';
        const marker = document.createElement('span');
        marker.className = 'final-part-missing-marker';
        marker.setAttribute('aria-hidden', 'true');
        marker.textContent = '+';
        row.appendChild(marker);
        const details = document.createElement('div');
        details.className = 'final-part-details';
        const title = document.createElement('h4');
        title.textContent = components[key] || key;
        const note = document.createElement('p');
        note.className = 'final-part-meta';
        note.textContent = required
            ? 'Required part — not selected yet.'
            : 'Optional part — not selected.';
        details.append(title, note);
        row.appendChild(details);
        row.appendChild(createFinalStatusChip(required ? 'missing' : 'optional', required ? 'Not selected' : 'Optional'));
        return row;
    }
    function renderFinalBikePreview() {
        const target = $('finalBikePreviewSvg');
        const source = $('interactiveBikeSvg');
        if (!target || !source || !source.innerHTML.trim()) return;
        target.innerHTML = source.innerHTML;
        target.setAttribute('viewBox', source.getAttribute('viewBox') || '0 0 700 390');
        target.querySelectorAll('[data-component]').forEach(node => {
            const key = node.getAttribute('data-component');
            node.classList.toggle('is-selected', Boolean(key && draft[key]));
        });
        target.setAttribute('aria-label', `${bikeType() || 'Bicycle'} build preview`);
    }
    function renderFinalParts(entries) {
        const host = $('finalPartsGroups');
        if (!host) return;
        host.replaceChildren();
        setText('finalPartsCount', `${entries.length} part${entries.length === 1 ? '' : 's'}`);
        if (!entries.length) {
            const empty = document.createElement('p');
            empty.className = 'final-empty-note';
            empty.textContent = 'No parts have been selected yet. You can still save this plan and add parts later.';
            host.appendChild(empty);
        } else {
            const selectedKeys = new Set();
            allowedAssemblyStages().forEach(stage => {
                const stageKeys = stage.components.filter(key => draft[key]);
                if (!stageKeys.length) return;
                const group = document.createElement('section');
                group.className = 'final-part-group';
                const heading = document.createElement('h4');
                heading.className = 'final-part-group-title';
                heading.textContent = stage.label;
                group.appendChild(heading);
                stageKeys.forEach(key => {
                    selectedKeys.add(key);
                    group.appendChild(createFinalPartRow(key, draft[key], selectedPartCompatibility(key, draft[key])));
                });
                host.appendChild(group);
            });
            const unstaged = entries.filter(([key]) => !selectedKeys.has(key));
            if (unstaged.length) {
                const group = document.createElement('section');
                group.className = 'final-part-group';
                const heading = document.createElement('h4');
                heading.className = 'final-part-group-title';
                heading.textContent = 'Other Parts';
                group.appendChild(heading);
                unstaged.forEach(([key, part]) => {
                    group.appendChild(createFinalPartRow(key, part, selectedPartCompatibility(key, part)));
                });
                host.appendChild(group);
            }
        }
        const stages = allowedAssemblyStages();
        const requiredKeys = new Set();
        stages.forEach(stage => stage.required.forEach(key => requiredKeys.add(key)));
        const missingOptional = allowedComponents().filter(key => !draft[key] && !requiredKeys.has(key));
        if (missingOptional.length) {
            const note = document.createElement('p');
            note.className = 'final-optional-note';
            note.textContent = `Optional parts not selected: ${missingOptional.map(key => components[key] || key).join(', ')}.`;
            host.appendChild(note);
        }
    }
    function renderFinalCompatibility(results) {
        const host = $('finalCompatibilityList');
        if (!host) return;
        host.replaceChildren();
        setText('finalCompatibilitySummary', finalCompatibilitySummary(results));
        if (!results.length) {
            const empty = document.createElement('p');
            empty.className = 'final-empty-note';
            empty.textContent = 'No parts selected yet, so there are no fit results to check.';
            host.appendChild(empty);
            return;
        }
        const order = { incompatible: 0, unverified: 1, compatible: 2 };
        [...results].sort((a, b) => order[a.state] - order[b.state]).forEach(result => {
            const item = document.createElement('article');
            item.className = `final-compat-item is-${result.state}`;
            const head = document.createElement('div');
            head.className = 'final-compat-head';
            const title = document.createElement('div');
            title.className = 'final-compat-title';
            const label = document.createElement('span');
            label.textContent = components[result.key] || result.key;
            const name = document.createElement('strong');
            name.textContent = result.part.title || 'Unnamed product';
            title.append(label, name);
            head.append(title, createFinalStatusChip(result.state, result.label));
            item.appendChild(head);
            const detail = document.createElement('p');
            detail.className = 'final-compat-detail';
            detail.textContent = result.detail;
            item.appendChild(detail);
            if (result.warnings.length > 1) {
                const more = document.createElement('p');
                more.className = 'final-compat-more';
                more.textContent = `${result.warnings.length - 1} additional fit warning${result.warnings.length - 1 === 1 ? '' : 's'} found for this part.`;
                item.appendChild(more);
            }
            host.appendChild(item);
        });
    }
    function renderFinalReview() {
        const entries = Object.entries(draft);
        renderSaveSummary();
        const results = entries.map(([key, part]) => ({ key, part, ...selectedPartCompatibility(key, part) }));
        renderFinalBikePreview();
        renderFinalParts(entries);
        renderFinalCompatibility(results);
        setText('finalOverviewCompatibility', finalCompatibilityOverview(results));
        const total = totalCost();
        const budget = budgetValue();
        const remaining = budget - total;
        const remainingEl = $('saveBudgetRemaining');
        setText('finalBudgetPartCount', String(entries.length));
        setText('finalBudgetAmount', budget ? money(budget) : 'No budget set');
        setText('saveBuildTotal', money(total));
        if (remainingEl) {
            remainingEl.textContent = budget ? (remaining < 0 ? '-' + money(Math.abs(remaining)) : money(remaining)) : 'Not set';
            remainingEl.classList.toggle('is-negative', budget > 0 && remaining < 0);
        }
        const budgetBar = $('finalBudgetBar');
        if (budgetBar) {
            const ratio = budget > 0 ? Math.min(1, total / budget) : 0;
            budgetBar.style.width = `${Math.round(ratio * 100)}%`;
            const track = budgetBar.parentElement;
            if (track) {
                track.classList.toggle('is-over', budget > 0 && total > budget);
                track.classList.toggle('is-empty', !budget || total <= 0);
            }
        }
        const unknownPriceCount = entries.filter(([, part]) => {
            const price = Number(part.price);
            return !Number.isFinite(price) || price <= 0;
        }).length;
        const priceNote = unknownPriceCount
            ? ` ${unknownPriceCount} selected part${unknownPriceCount === 1 ? ' has' : 's have'} no listed price, so the total may be incomplete.`
            : '';
        const budgetMessage = $('finalBudgetMessage');
        if (budgetMessage) {
            budgetMessage.classList.toggle('is-over', budget > 0 && remaining < 0);
            if (!budget) {
                budgetMessage.textContent = 'No plan budget set. You can still save this build plan.' + priceNote;
            } else if (remaining < 0) {
                budgetMessage.textContent = `This build is ${money(Math.abs(remaining))} over your plan budget.` + priceNote;
            } else {
                budgetMessage.textContent = `${money(remaining)} remains in your plan budget.` + priceNote;
            }
        }
        if (!planSaved) {
            const message = $('savePlanMessage');
            if (message) {
                message.textContent = '';
                message.classList.remove('is-error');
            }
            const button = $('savePlanButton');
            if (button) {
                button.disabled = false;
                button.textContent = config.projectId ? 'Update Build Plan' : 'Save Build to My Garage';
            }
        }
    }
    async function savePlan() {
        if (isSavingPlan || planSaved) return;
        if (!bikeType()) {
            showStep('type');
            setText('typeMessage', 'Choose a bicycle type first.');
            return;
        }
        if (!$('bicycleName').value.trim()) $('bicycleName').value = `My ${bikeType()}`;
        if (!$('buildName').value.trim()) $('buildName').value = `${bikeType()} Build`;
        const button = $('savePlanButton');
        const message = $('savePlanMessage');
        isSavingPlan = true;
        if (button) {
            button.disabled = true;
            button.textContent = 'Saving...';
        }
        if (message) {
            message.classList.remove('is-error');
            message.textContent = 'Saving your bicycle plan...';
        }
        const payload = {
            csrfToken: config.csrfToken,
            projectId: Number(config.projectId || 0),
            bicycleId: selectedBicycleId,
            bicycleName: $('bicycleName').value.trim(),
            bicycleType: bikeType(),
            bicycleBrand: $('bikeBrand').value.trim(),
            bicycleModel: $('bikeModel').value.trim(),
            buildName: $('buildName').value.trim() || `${bikeType()} Build`,
            budget: budgetValue(),
            parts: Object.entries(draft).map(([key, part]) => ({
                ...part,
                component_key: key,
                component_label: components[key] || key
            }))
        };
        try {
            const response = await fetch('save_plan.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json'
                },
                body: JSON.stringify(payload)
            });
            const data = await response.json().catch(() => null);
            if (!response.ok || !data || !data.success) {
                throw new Error((data && data.message) || 'Unable to save your plan.');
            }
            planSaved = true;
            try {
                localStorage.removeItem(draftKey);
            } catch (_) {}
            // No intermediate success screen; redirect straight to My Garage on success.
            window.location.href = config.dashboardUrl || '../bicycles.php';
        } catch (error) {
            if (message) {
                message.textContent = error && error.message ? error.message : 'Unable to save your plan.';
                message.classList.add('is-error');
                message.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            } else {
                setText('savePlanMessage', error && error.message ? error.message : 'Unable to save your plan.');
            }
        } finally {
            isSavingPlan = false;
            if (!planSaved && button) {
                button.disabled = false;
                button.textContent = config.projectId ? 'Update Build Plan' : 'Save Build to My Garage';
            }
        }
    }
    const moveSetupBike = direction => {
        const current = Math.max(0, bicycleTypes.indexOf(previewBikeType));
        const next = (current + direction + bicycleTypes.length) % bicycleTypes.length;
        showSetupBikePreview(bicycleTypes[next], direction);
    };
    $('setupBikePrevious').addEventListener('click', () => moveSetupBike(-1));
    $('setupBikeNext').addEventListener('click', () => moveSetupBike(1));
    $('confirmBikeType').addEventListener('click', () => setBikeType(previewBikeType));
    const isCompactViewport = window.matchMedia && window.matchMedia('(max-width: 850px)').matches;
    setCustomizerOpen(!isCompactViewport);
    if (isCompactViewport && $('builderLiveSummary')) $('builderLiveSummary').open = false;
    document.querySelectorAll('[data-progress]').forEach(button => {
        button.addEventListener('click', () => {
            if (!button.disabled) showStep(button.dataset.progress);
        });
    });

    document.addEventListener('builder:model-rendered', () => updateSummary());
    $('toBikeModel').addEventListener('click', () => {
        const budgetField = $('targetBudget');
        if (!budgetField.checkValidity()) {
            setText('typeMessage', 'Enter a budget from ₱0 to ₱9,999,999,999.99, with up to two decimal places.');
            budgetField.reportValidity();
            return;
        }
        if (!bikeType()) {
            setText('typeMessage', 'Choose a bicycle type before continuing.');
            return;
        }
        if (!$('bicycleName').value.trim()) $('bicycleName').value = `My ${bikeType()}`;
        if (!$('buildName').value.trim()) $('buildName').value = `${bikeType()} Build`;
        setText('typeMessage', '');
        updateSummary();
        saveDraftLocally();
        showStep('model');
        syncAssemblyBrowser();
        if (!isCompactViewport) setCustomizerOpen(true);
        if (activeComponent) searchMarketplace(false);
    });
    $('filterToggle').addEventListener('click', () => {
        setPriceFilterOpen($('filterPanel').hidden);
    });
    $('applyPriceFilter').addEventListener('click', () => {
        updatePriceFilterState();
        const price = readPriceFilter();
        if (price.min > price.max) {
            $('builderMessage').textContent = 'Minimum price cannot be greater than maximum price.';
            return;
        }
        searchMarketplace(false);
    });
    $('clearPriceFilter').addEventListener('click', () => {
        $('budgetMin').value = '';
        $('budgetMax').value = '';
        $('productBrand').value = '';
        updatePriceFilterState();
        updateBrandFilterButtons();
        searchMarketplace(false);
    });
    updatePriceFilterState();
    updateBrandFilterButtons();
    document.querySelectorAll('[data-brand-filter]').forEach(button => {
        button.addEventListener('click', () => {
            $('productBrand').value = button.dataset.brandFilter || '';
            updateBrandFilterButtons();
            updatePriceFilterState();
        });
    });
    $('productBrand').addEventListener('input', () => {
        updateBrandFilterButtons();
        updatePriceFilterState();
    });
    $('budgetMin').addEventListener('input', updatePriceFilterState);
    $('budgetMax').addEventListener('input', updatePriceFilterState);
    $('builderSearchForm').addEventListener('submit', event => {
        event.preventDefault();
        updatePriceFilterState();
        searchMarketplace(false);
    });
    const compatibilityFitFilter = $('compatibilityFitFilter');
    if (compatibilityFitFilter) compatibilityFitFilter.addEventListener('change', renderSearchProducts);
    $('loadMoreResults').addEventListener('click', () => searchMarketplace(true));
    $('showAllSizesAnyway').addEventListener('change', event => {
        showAllResults = event.target.checked;
        if (showAllResults) compatibilityFilters = {};
        searchMarketplace(false);
    });
    $('customizerDrawerToggle').addEventListener('click', () => {
        setCustomizerOpen(!$('componentCustomizerPanel').classList.contains('is-open'));
    });
    $('cancelProductSelection').addEventListener('click', () => {
        clearPendingProduct();
        closeProductConfirmation();
        $('productKeyword').focus();
    });
    $('productConfirmDialog').addEventListener('click', event => {
        if (event.target === $('productConfirmDialog')) {
            clearPendingProduct();
            closeProductConfirmation();
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !$('productConfirmDialog').hidden) {
            clearPendingProduct();
            closeProductConfirmation();
            $('productKeyword').focus();
        }
    });
    $('confirmAddProduct').addEventListener('click', () => addPendingProduct(false));
    $('budgetContinueAnyway').addEventListener('click', () => {
        budgetOverrideConfirmed = true;
        const hasFitWarnings = compatibilityResult.warnings.length > 0;
        if (hasFitWarnings && !compatibilityOverrideConfirmed) {
            renderConfirmation();
            return;
        }
        addPendingProduct(hasFitWarnings);
    });
    $('budgetChooseAnother').addEventListener('click', () => {
        clearPendingProduct();
        closeProductConfirmation();
        setCustomizerOpen(true);
        $('productKeyword').focus();
    });
    $('addAnyway').addEventListener('click', () => {
        compatibilityOverrideConfirmed = true;
        if (productBudgetState(pendingProduct).state === 'over' && !budgetOverrideConfirmed) {
            renderConfirmation();
            return;
        }
        addPendingProduct(true);
    });
    $('findCompatibleParts').addEventListener('click', () => {
        compatibilityFilters = suggestedFilters(activeComponent);
        showAllResults = false;
        $('showAllSizesAnyway').checked = false;
        $('compatibilityFilterBanner').hidden = Object.keys(compatibilityFilters).length === 0;
        setText('compatibilityFilterMessage', 'Looking for listings with matching specifications. Items without specifications may still need manual checking.');
        clearPendingProduct();
        closeProductConfirmation();
        setCustomizerOpen(true);
        searchMarketplace(false);
    });
    $('toReviewFromModel').addEventListener('click', () => {
        saveDraftLocally();
        showStep('review');
    });
    $('backToBikeType').addEventListener('click', () => showStep('type'));
    $('backToModelFromReview').addEventListener('click', () => showStep('model'));
    $('toSaveCreation').addEventListener('click', () => {
        setText('savePlanMessage', '');
        showStep('save');
    });
    $('backToReviewFromSave').addEventListener('click', () => showStep('review'));
    const finalChangeSelections = $('finalChangeSelections');
    if (finalChangeSelections) finalChangeSelections.addEventListener('click', () => showStep('review'));
    const finalEditSelections = $('finalEditSelections');
    if (finalEditSelections) finalEditSelections.addEventListener('click', () => showStep('review'));
    $('savePlanButton').addEventListener('click', savePlan);
    $('cancelEditButton').addEventListener('click', () => {
        try { localStorage.removeItem(draftKey); } catch (_) {}
        window.location.href = config.dashboardUrl || '../bicycles.php';
    });
    const restoredValue = (field, fallback) => restoredDraft && Object.prototype.hasOwnProperty.call(restoredDraft, field)
        ? restoredDraft[field]
        : fallback;
    const fieldDefaults = {
        bicycleName: restoredValue('bicycleName', initial.bicycleName || ''),
        buildName: restoredValue('buildName', initial.projectName || ''),
        bikeBrand: restoredValue('bikeBrand', initial.bikeBrand || ''),
        bikeModel: restoredValue('bikeModel', initial.bikeModel || ''),
        targetBudget: restoredValue('budget', Number(initial.budget || 0) || '')
    };
    ['bicycleName', 'buildName', 'bikeBrand', 'bikeModel', 'targetBudget'].forEach(id => {
        $(id).value = fieldDefaults[id];
        $(id).addEventListener('input', () => {
            if (id === 'targetBudget') updateSummary();
            renderSaveSummary();
            saveDraftLocally();
        });
    });
    const savedBicycle = $('savedBicycle');
    if (savedBicycle) {
        const savedBicycleId = String(selectedBicycleId || '');
        savedBicycle.value = savedBicycleId;
        if (savedBicycle.value !== savedBicycleId) {
            selectedBicycleId = 0;
            savedBicycle.value = '';
        }
        savedBicycle.addEventListener('change', () => {
            const previousSelection = {
                bicycleId: selectedBicycleId,
                bicycleName: $('bicycleName').value,
                buildName: $('buildName').value,
                brand: $('bikeBrand').value,
                model: $('bikeModel').value
            };
            const option = savedBicycle.options[savedBicycle.selectedIndex];
            selectedBicycleId = savedBicycle.value ? Number(savedBicycle.value) : 0;
            if (selectedBicycleId && option) {
                const type = option.dataset.type || '';
                $('bicycleName').value = option.dataset.name || '';
                $('bikeBrand').value = option.dataset.brand || '';
                $('bikeModel').value = option.dataset.model || '';
                if (!$('buildName').value.trim()) {
                    $('buildName').value = `${option.dataset.name || 'My Bicycle'} Build`;
                }
                if (type) {
                    previewBikeType = type;
                    showSetupBikePreview(type, 1);
                    if (setBikeType(type) === false) {
                        selectedBicycleId = previousSelection.bicycleId;
                        savedBicycle.value = String(previousSelection.bicycleId || '');
                        $('bicycleName').value = previousSelection.bicycleName;
                        $('buildName').value = previousSelection.buildName;
                        $('bikeBrand').value = previousSelection.brand;
                        $('bikeModel').value = previousSelection.model;
                        return;
                    }
                }
            } else {
                $('bicycleName').value = '';
                $('bikeBrand').value = '';
                $('bikeModel').value = '';
            }
            saveDraftLocally();
        });
    }
    const restoredType = restoredDraft && restoredDraft.bikeType;
    const selectedType = config.bikeTypes && config.bikeTypes.includes(restoredType)
        ? restoredType
        : initial.bikeType || '';
    if (selectedType) {
        previewBikeType = selectedType;
        setBikeType(selectedType);
    }
    showSetupBikePreview(previewBikeType, 1);
    if (config.projectId) {
        $('cancelEditButton').hidden = false;
        $('savePlanButton').textContent = 'Update Build Plan';
    }
    updateSummary();
    saveDraftLocally();
    checkMarketplaceStatus();
    showStep('type');
});
