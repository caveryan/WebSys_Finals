
document.addEventListener('DOMContentLoaded', () => {
    const config = window.BICYCLE_BUILDER || {};
    const initial = config.initial || {};
    const components = config.components || {};
    const componentMap = config.bikeComponentMap || {};
    const $ = id => document.getElementById(id);
    const screens = [...document.querySelectorAll('.builder-screen')];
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
    const allowedComponents = (type = bikeType()) => componentMap[type] || Object.keys(components);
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
    let activeComponent = '';
    let assemblyStageId = restoredDraft && restoredDraft.assemblyStageId || 'frame';
    let pendingProduct = null;
    let compatibilityResult = null;
    let filterMode = 'brand';
    let compatibilityFilters = {};
    let showAllResults = false;
    let searchPage = 1;
    let searchParams = null;
    let searchProducts = [];
    let isLoadingMore = false;
    let searchRequestId = 0;
    let previewedComponentKey = '';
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
                savedAt: new Date().toISOString()
            }));
            if (status) status.textContent = 'Draft saved on this device';
        } catch (_) {
            if (status) status.textContent = 'Local draft storage is unavailable';
        }
    }
    function showStep(step) {
        screens.forEach(screen => {
            const active = screen.dataset.step === step;
            screen.hidden = !active;
            screen.classList.toggle('active', active);
        });
        const order = ['type', 'model', 'search', 'confirm', 'review'];
        document.querySelectorAll('[data-progress]').forEach(item => {
            const index = order.indexOf(item.dataset.progress);
            const current = order.indexOf(step);
            item.classList.toggle('active', index === current);
            item.classList.toggle('completed', index < current);
            if (index === current) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function setBikeType(type) {
        if (!type) return;
        const previousType = bikeType();
        $('bikeTypeValue').value = type;
        if (previousType && previousType !== type) {
            const allowed = new Set(allowedComponents(type));
            Object.keys(draft).forEach(key => { if (!allowed.has(key)) delete draft[key]; });
        }
        setText('typeMessage', '');
        setText('modelTitle', `Build your ${type}`);
        setText('bikeSelectionStatus', 'Selected: ' + type);
        const selectButton = $('confirmBikeType');
        if (selectButton) selectButton.textContent = 'Selected ✓';
        setText('bikeDiagramLabel', `${type} 2D Model`);
        const allowed = new Set(allowedComponents(type));
        document.querySelectorAll('.bike-part-marker, .bike-component-drawing, .interactive-bike-svg > g[data-component]').forEach(element => {
            setElementVisible(element, allowed.has(element.dataset.component));
        });
        if (window.renderBuilderBikeModels) window.renderBuilderBikeModels(type);
        updateSummary();
        saveDraftLocally();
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
    function updateWarningMarkers() {
        const flagged = new Set();
        Object.entries(draft).forEach(([slot, part]) => {
            if (part.forced_incompatible) flagged.add(slot);
            const current = { ...draft };
            delete current[slot];
            checkCompatibility(part, slot, current).warnings.forEach(warning => {
                flagged.add(slot);
                flagged.add(warning.relatedSlot);
            });
        });
        document.querySelectorAll('.bike-part-marker').forEach(marker => {
            marker.classList.toggle('has-fit-warning', flagged.has(marker.dataset.component));
        });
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
    function setAssemblyStage(stageId) {
        const stages = allowedAssemblyStages();
        const targetIndex = stages.findIndex(stage => stage.id === stageId);
        const currentIndex = stages.findIndex(stage => stage.id === assemblyStageId);
        if (targetIndex < 0) return;
        if (targetIndex > 0 && !hasValidFrameSelection()) {
            assemblyStageId = stages[0].id;
            updateAssemblyStageUI();
            setText('modelMessage', 'Select a valid frame before continuing to Fork.');
            return;
        }
        if (currentIndex < 0) {
            assemblyStageId = stages[0].id;
            updateAssemblyStageUI();
            return;
        }
        if (targetIndex > currentIndex) {
            const targetComplete = isAssemblyStageComplete(stages[targetIndex], stages);
            if (targetIndex !== currentIndex + 1 && !targetComplete) {
                setText('modelMessage', 'Complete the earlier stages in order or choose a completed stage.');
                return;
            }
            if (!targetComplete) {
                const currentStage = stages[currentIndex];
                const issues = getAssemblyStageIssues(currentStage, stages);
                if (issues.missing.length || issues.incompatible.length) {
                    const messages = issues.missing.map(key => 'Select ' + (components[key] || key));
                    issues.incompatible.forEach(key => messages.push('Replace ' + (components[key] || key) + ' with a compatible part'));
                    setText('modelMessage', messages.join('. ') + ' before continuing to ' + stages[targetIndex].label + '.');
                    return;
                }
            }
        }
        assemblyStageId = stageId;
        setText('modelMessage', '');
        updateAssemblyStageUI();
        syncAssemblyBrowser();
        saveDraftLocally();
    }
    function renderAssemblyComponentChoices(stage) {
        const choices = $('assemblyComponentChoices');
        if (!choices) return;
        choices.replaceChildren();
        stage.components.forEach(key => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'assembly-component-choice';
            button.classList.toggle('is-current', key === activeComponent);
            button.classList.toggle('is-selected', Boolean(draft[key]));
            button.setAttribute('aria-pressed', String(key === activeComponent));
            const label = document.createElement('span');
            label.textContent = components[key] || key;
            const state = document.createElement('small');
            state.textContent = draft[key] ? 'Selected' : stage.required.includes(key) ? 'Required' : 'Optional';
            button.append(label, state);
            button.addEventListener('click', () => selectComponent(key));
            choices.appendChild(button);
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
        const nextStage = stages[stageIndex + 1];
        const completedStages = stages.filter(item => isAssemblyStageComplete(item, stages)).length;
        const completionPercent = Math.round((completedStages / stages.length) * 100);
        setText('assemblyStageTitle', stage.label);
        setText('assemblyStageDescription', stage.description);
        setText('assemblyStageCount', completedStages + ' of ' + stages.length + ' stages completed (' + completionPercent + '%)');
        renderAssemblyComponentChoices(stage);
        const issues = getAssemblyStageIssues(stage, stages);
        const statusParts = issues.missing.map(key => 'Select ' + (components[key] || key));
        issues.incompatible.forEach(key => statusParts.push('Replace ' + (components[key] || key) + ' with a compatible part'));
        const requirementStatus = stage.id === 'frame' && !hasValidFrameSelection()
            ? 'Select a valid frame before continuing to Fork.'
            : statusParts.length
                ? statusParts.join('. ') + (nextStage ? ' before continuing to ' + nextStage.label + '.' : ' to complete this stage.')
                : stage.required.length
                    ? nextStage
                        ? 'Required components selected. You can continue to ' + nextStage.label + '.'
                        : 'Assembly complete. All required components are selected.'
                    : 'No required components for this bicycle type.';
        setText('assemblyStageSelectionStatus', requirementStatus);
        const progress = $('assemblyStageProgress');
        if (progress) {
            progress.max = stages.length;
            progress.value = completedStages;
            progress.setAttribute('aria-valuetext', `Stage ${stageIndex + 1} of ${stages.length}: ${stage.label}`);
        }
        const allowed = new Set(allowedComponents());
        const visibleComponents = new Set(stage.components);
        const navigation = $('assemblyStageNavigation');
        if (navigation) {
            navigation.replaceChildren();
            stages.forEach((item, index) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'assembly-stage-chip';
                const number = document.createElement('span');
                number.className = 'assembly-stage-number';
                number.textContent = String(index + 1);
                const label = document.createElement('span');
                label.className = 'assembly-stage-label';
                label.textContent = item.label;
                const selectedCount = item.components.filter(hasValidComponentSelection).length;
                const selectionCount = document.createElement('span');
                selectionCount.className = 'assembly-stage-selection-count';
                selectionCount.textContent = `${selectedCount}/${item.components.length} parts`;
                button.classList.toggle('has-selections', selectedCount > 0);
                button.append(number, label, selectionCount);
                const itemIssues = getAssemblyStageIssues(item, stages);
                const complete = isAssemblyStageComplete(item, stages);
                const stageStatus = !item.required.length
                    ? 'optional components'
                    : complete
                        ? 'required components selected'
                        : itemIssues.incompatible.length
                            ? 'compatibility needs correction'
                            : 'required components missing';
                button.setAttribute('aria-label', 'Stage ' + (index + 1) + ': ' + item.label + ', ' +
                    selectedCount + ' of ' + item.components.length + ' parts selected, ' + stageStatus);
                const currentStage = stages[stageIndex];
                const lockedForFrame = index > 0 && !hasValidFrameSelection();
                const lockedForOrder = !complete && index > stageIndex + 1;
                const lockedForSelection = !complete && index === stageIndex + 1 && !isAssemblyStageComplete(currentStage, stages);
                if (lockedForFrame || lockedForOrder || lockedForSelection) {
                    button.disabled = true;
                    button.title = lockedForFrame
                        ? 'Select a valid frame to unlock this stage.'
                        : lockedForOrder
                            ? 'Complete the earlier assembly stages in order.'
                            : 'Select or replace the current stage components before continuing.';
                }
                if (item.id === stage.id) button.setAttribute('aria-current', 'step');
                button.classList.toggle('is-complete', complete);
                button.classList.toggle('is-current', item.id === stage.id);
                button.addEventListener('click', () => setAssemblyStage(item.id));
                navigation.appendChild(button);
            });
        }
    }
    function syncAssemblyBrowser() {
        const stage = allowedAssemblyStages().find(item => item.id === assemblyStageId);
        if (!stage) return;
        if (!stage.components.length) {
            searchRequestId += 1;
            activeComponent = '';
            searchParams = null;
            searchProducts = [];
            renderAssemblyComponentChoices(stage);
            return;
        }
        const key = stage.required.find(item => !draft[item]) ||
            stage.components.find(item => !draft[item]) ||
            stage.required[0] || stage.components[0];
        if (!key) return;
        if (activeComponent !== key) prepareComponentSearch(key);
        renderAssemblyComponentChoices(stage);
    }
    function updateSummary() {
        const entries = Object.entries(draft);
        const total = totalCost();
        const allowed = new Set(allowedComponents());
        setText('modelPartCount', entries.length);
        setText('modelPartTotal', money(total));
        setText('modelSideTotal', money(total));
        setText('modelTargetBudget', budgetValue() ? money(budgetValue()) : 'Not set');
        const list = $('modelSelectedParts');
        list.replaceChildren();
        setText('modelSelectedCount', `${entries.length} part${entries.length === 1 ? '' : 's'}`);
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
            price.textContent = money(part.price);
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
        Object.keys(components).forEach(key => {
            const selected = Boolean(draft[key]);
            document.querySelectorAll(`.bike-part-marker[data-component="${key}"]`).forEach(node => {
                node.classList.toggle('has-part', selected);
                node.classList.toggle('is-previewed', key === previewedComponentKey);
            });
            document.querySelectorAll(`.bike-component-drawing[data-component="${key}"], .interactive-bike-svg > g[data-component="${key}"]:not(.bike-part-marker)`).forEach(node => {
                const previewed = key === previewedComponentKey;
                const genericFramePreview = key === 'frame' && !draft.frame;
                setElementVisible(node, allowed.has(key) && (selected || previewed || genericFramePreview));
                node.classList.toggle('is-selected', selected);
                node.classList.toggle('is-previewed', previewed);
            });
        });
        const wheelGuides = $('interactiveBikeSvg').querySelector('.bike-wheel-guides');
        if (wheelGuides) setElementVisible(wheelGuides, !draft.front_tire || !draft.rear_tire);
        updateWarningMarkers();
        updateAssemblyStageUI();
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
    function setFilterMode(mode) {
        filterMode = mode;
        const modeSelect = $('searchFilterMode');
        if (modeSelect && modeSelect.value !== mode) modeSelect.value = mode;
        document.querySelectorAll('[data-filter-mode]').forEach(button => {
            button.classList.toggle('active', button.dataset.filterMode === mode);
        });
        $('brandFilterPanel').hidden = mode !== 'brand';
        $('budgetFilterPanel').hidden = mode !== 'budget';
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
        compatibilityResult = null;
        compatibilityFilters = {};
        showAllResults = false;
        searchPage = 1;
        searchParams = null;
        searchProducts = [];
        setText('searchComponentTitle', components[key]);
        setText('searchSelectedComponent', components[key]);
        $('productKeyword').value = '';
        $('productBrand').value = '';
        $('budgetPreset').value = '500';
        $('customBudget').value = '';
        $('customBudget').hidden = true;
        $('customBudgetLabel').hidden = true;
        $('showAllSizesAnyway').checked = false;
        $('compatibilityFilterBanner').hidden = true;
        $('builderResultsToolbar').hidden = true;
        $('builderMessage').textContent = '';
        $('builderResults').replaceChildren();
        previewedComponentKey = '';
        document.querySelectorAll('.bike-part-marker').forEach(node => {
            node.classList.toggle('active', node.dataset.component === key);
        });
        setFilterMode('brand');
        return true;
    }
    function selectComponent(key) {
        if (!components[key] || !allowedComponents().includes(key)) return;
        const stages = allowedAssemblyStages();
        const currentStageIndex = stages.findIndex(stage => stage.id === assemblyStageId);
        const componentStageIndex = stages.findIndex(stage => stage.components.includes(key));
        if (currentStageIndex < 0 || componentStageIndex < 0 || !stages[currentStageIndex].components.includes(key)) {
            const message = componentStageIndex > currentStageIndex
                ? 'Complete the ' + (stages[currentStageIndex] ? stages[currentStageIndex].label : 'current') + ' stage before selecting ' + components[key] + '.'
                : 'Use Previous to return to the ' + (stages[componentStageIndex] ? stages[componentStageIndex].label : 'correct') + ' stage before changing ' + components[key] + '.';
            setText('modelMessage', message);
            return;
        }

        // Native localhost confirmation for every component selected in Step 2.
        if (!window.confirm('Do you want to proceed to Step 3?')) return;

        prepareComponentSearch(key);
        showStep('search');
        searchMarketplace(false);
    }
    function readBudget() {
        const value = $('budgetPreset').value;
        if (value === 'any') return '';
        if (value === 'custom') {
            const custom = Number($('customBudget').value);
            return custom > 0 ? String(custom) : '';
        }
        return value;
    }
    function matchesBrand(product, brand) {
        if (!brand) return true;
        const wanted = brand.toLowerCase();
        return String(product.brand || '').toLowerCase().includes(wanted) ||
            String(product.title || '').toLowerCase().includes(wanted);
    }
    function sortProducts(products) {
        const sorted = [...products];
        const mode = $('productSort').value;
        if (mode === 'price_low') sorted.sort((a, b) => Number(a.price || 0) - Number(b.price || 0));
        if (mode === 'price_high') sorted.sort((a, b) => Number(b.price || 0) - Number(a.price || 0));
        if (mode === 'rating') sorted.sort((a, b) => Number(b.rating || 0) - Number(a.rating || 0));
        return sorted;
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
        fit.className = 'builder-product-fit-note';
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
    function createProductCard(product) {
        const card = document.createElement('article');
        card.className = 'builder-product-card live-product-card';
        card.appendChild(createImage(product.image, product.title || 'Bicycle component'));
        const details = document.createElement('div');
        details.className = 'live-product-details';
        const title = document.createElement('h3');
        title.textContent = product.title || 'Unnamed product';
        const price = document.createElement('strong');
        price.className = 'live-product-price';
        price.textContent = money(product.price);
        const marketplace = document.createElement('p');
        marketplace.textContent = `Marketplace: ${product.source || 'Lazada'}`;
        const seller = document.createElement('p');
        seller.textContent = `Seller: ${product.seller_name || 'Marketplace seller'}`;
        const brand = document.createElement('p');
        brand.textContent = product.brand && product.brand !== 'No Brand'
            ? `Brand: ${product.brand}`
            : 'Brand not provided';
        details.append(title, price, marketplace, seller, brand, productFitSummary(product));
        if (Number(product.rating || 0) > 0) {
            const rating = document.createElement('p');
            rating.textContent = `Rating: ${Number(product.rating).toFixed(1)} / 5${product.review_count ? ` · ${product.review_count} review(s)` : ''}`;
            details.appendChild(rating);
        }
        const linkUrl = safeUrl(product.url);
        if (linkUrl) {
            const link = document.createElement('a');
            link.href = linkUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = 'View original listing';
            link.className = 'live-product-link';
            details.appendChild(link);
        }
        const choose = document.createElement('button');
        choose.type = 'button';
        choose.className = 'builder-primary-button';
        choose.textContent = 'Choose This Part';
        choose.addEventListener('click', () => chooseProduct(product));
        details.appendChild(choose);
        card.appendChild(details);
        return card;
    }
    function renderSearchProducts() {
        const resultList = $('builderResults');
        resultList.replaceChildren();
        sortProducts(searchProducts).forEach(product => {
            resultList.appendChild(createProductCard(product));
        });
        $('builderResultsToolbar').hidden = searchProducts.length === 0;
    }
    async function searchMarketplace(append = false) {
        if (!activeComponent) {
            $('builderMessage').textContent = 'Choose a component in Build before searching for its parts.';
            return;
        }
        if (append && isLoadingMore) return;
        const extra = $('productKeyword').value.trim();
        const brand = filterMode === 'brand' ? $('productBrand').value.trim() : '';
        const maxBudget = filterMode === 'budget' ? readBudget() : '';
        if (filterMode === 'budget' && $('budgetPreset').value === 'custom' && !maxBudget) {
            $('builderMessage').textContent = 'Enter a valid custom maximum price.';
            return;
        }
        const requestId = ++searchRequestId;
        if (!append) {
            isLoadingMore = false;
            const query = ['bicycle', bikeType(), components[activeComponent], extra, brand].filter(Boolean).join(' ');
            searchParams = new URLSearchParams({ q: query });
            if (brand) searchParams.set('brand', brand);
            if (maxBudget) searchParams.set('max_budget', maxBudget);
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
            $('builderResultsToolbar').hidden = true;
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
            const budgetLimit = searchParams?.get('max_budget') || '';
            if (brandValue) products = products.filter(product => matchesBrand(product, brandValue));
            if (budgetLimit) {
                products = products.filter(product =>
                    Number(product.price || 0) > 0 && Number(product.price) <= Number(budgetLimit)
                );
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
                $('builderMessage').textContent = `No matching listings found. Try a different keyword, brand, or budget.${warningText}`;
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
        const current = { ...draft };
        delete current[activeComponent];
        compatibilityResult = checkCompatibility(product, activeComponent, current);
        renderConfirmation();
        showStep('confirm');
    }
    function renderConfirmation() {
        const card = $('confirmProductCard');
        card.replaceChildren();
        const warning = $('compatibilityWarning');
        const reviewNote = $('compatibilityReviewNote');
        const addButton = $('confirmAddProduct');
        const cancelButton = $('cancelProductSelection');
        if (!pendingProduct) {
            card.textContent = 'No part is awaiting confirmation. Choose a component and listing first.';
            warning.hidden = true;
            reviewNote.hidden = true;
            addButton.hidden = true;
            cancelButton.textContent = 'Back to Find Parts';
            return;
        }
        cancelButton.textContent = 'Cancel';
        const image = createImage(pendingProduct.image, pendingProduct.title || 'Selected product', 'builder-confirm-image');
        if (image) card.appendChild(image);
        const details = document.createElement('div');
        const title = document.createElement('h3');
        title.textContent = pendingProduct.title || 'Unnamed product';
        const price = document.createElement('strong');
        price.className = 'live-product-price';
        price.textContent = money(pendingProduct.price);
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
        addButton.hidden = warnings.length > 0;
        reviewNote.hidden = warnings.length > 0 || !compatibilityResult.unverified;
    }
    function addPendingProduct(force = false) {
        if (!pendingProduct || !activeComponent) return;
        if (draft[activeComponent] && !window.confirm(`Replace your current ${components[activeComponent]}?`)) return;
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
            source: pendingProduct.source || 'Lazada',
            item_id: pendingProduct.item_id || '',
            sku_id: pendingProduct.sku_id || '',
            compatibility: jsonCompatibility(pendingProduct),
            compatibility_status: status,
            forced_incompatible: Boolean(force && status === 'incompatible')
        };
        pendingProduct = null;
        compatibilityResult = null;
        previewedComponentKey = '';
        updateSummary();
        saveDraftLocally();
        showStep('model');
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
            price.textContent = money(part.price);
            details.append(label, title, price);
            if (part.forced_incompatible || part.compatibility_status === 'needs_review') {
                const note = document.createElement('small');
                note.className = part.forced_incompatible ? 'review-fit-warning' : 'review-fit-note';
                note.textContent = part.forced_incompatible
                    ? '⚠ Fit warning — added for later review'
                    : 'Specifications not verified';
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
        if (!budget) {
            message.textContent = 'No plan budget was entered. You can still save this plan.';
        } else if (remaining < 0) {
            message.textContent = `Your selected parts are ${money(Math.abs(remaining))} over the plan budget.`;
            message.classList.add('over-budget');
        } else {
            message.textContent = `You are ${money(remaining)} below the plan budget.`;
        }
    }
    async function savePlan() {
        if (!bikeType()) {
            showStep('type');
            setText('typeMessage', 'Choose a bicycle type first.');
            return;
        }
        if (!$('bicycleName').value.trim()) $('bicycleName').value = `My ${bikeType()}`;
        if (!$('buildName').value.trim()) $('buildName').value = `${bikeType()} Build`;
        const button = $('savePlanButton');
        button.disabled = true;
        button.textContent = 'Saving...';
        setText('savePlanMessage', 'Saving your bicycle plan...');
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
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Unable to save your plan.');
            }
            try {
                localStorage.removeItem(draftKey);
            } catch (_) {}
            setText('savePlanMessage', 'Saved! Returning to My Garage...');
            window.location.href = config.dashboardUrl || '../bicycles.php';
        } catch (error) {
            setText('savePlanMessage', error.message);
        } finally {
            button.disabled = false;
            button.textContent = config.projectId ? 'Update Build Plan' : 'Save Build Plan';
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
    });
    document.querySelectorAll('.bike-part-marker').forEach(element => {
        element.addEventListener('click', () => selectComponent(element.dataset.component));
        if (element.classList.contains('bike-part-marker')) {
            element.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    selectComponent(element.dataset.component);
                }
            });
        }
    });
    document.querySelectorAll('[data-filter-mode]').forEach(button => {
        button.addEventListener('click', () => setFilterMode(button.dataset.filterMode));
    });
    $('searchFilterMode').addEventListener('change', event => setFilterMode(event.target.value));
    $('budgetPreset').addEventListener('change', () => {
        const custom = $('budgetPreset').value === 'custom';
        $('customBudget').hidden = !custom;
        $('customBudgetLabel').hidden = !custom;
    });
    $('builderSearchForm').addEventListener('submit', event => {
        event.preventDefault();
        searchMarketplace(false);
    });
    $('productSort').addEventListener('change', renderSearchProducts);
    $('loadMoreResults').addEventListener('click', () => searchMarketplace(true));
    $('showAllSizesAnyway').addEventListener('change', event => {
        showAllResults = event.target.checked;
        if (showAllResults) compatibilityFilters = {};
        searchMarketplace(false);
    });
    $('backToModelFromSearch').addEventListener('click', () => showStep('model'));
    $('cancelProductSelection').addEventListener('click', () => showStep('search'));
    $('confirmAddProduct').addEventListener('click', () => addPendingProduct(false));
    $('addAnyway').addEventListener('click', () => addPendingProduct(true));
    $('findCompatibleParts').addEventListener('click', () => {
        compatibilityFilters = suggestedFilters(activeComponent);
        showAllResults = false;
        $('showAllSizesAnyway').checked = false;
        $('compatibilityFilterBanner').hidden = Object.keys(compatibilityFilters).length === 0;
        setText('compatibilityFilterMessage', 'Looking for listings with matching specifications. Items without specifications may still need manual checking.');
        showStep('search');
        searchMarketplace(false);
    });
    $('toReviewFromModel').addEventListener('click', () => {
        renderReview();
        saveDraftLocally();
        showStep('review');
    });
    $('backToBikeType').addEventListener('click', () => showStep('type'));
    $('backToModelFromReview').addEventListener('click', () => showStep('model'));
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
                    setBikeType(type);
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
