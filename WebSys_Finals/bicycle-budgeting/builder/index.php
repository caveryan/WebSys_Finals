
<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/bicycle_visuals.php';
require_login();

$pageTitle = 'Bicycle Builder';
$builderScriptPath = __DIR__ . '/../assets/js/builder.js';
$builderScriptVersion = is_file($builderScriptPath) ? filemtime($builderScriptPath) : APP_VERSION;
$modelScriptPath = __DIR__ . '/../assets/js/bicycle-model.js';
$modelScriptVersion = is_file($modelScriptPath) ? filemtime($modelScriptPath) : APP_VERSION;
$pdo = require __DIR__ . '/../config/database.php';
ensure_savings_budget_schema($pdo);
$userId = current_user_id();
$projectId = max(0, (int)(isset($_GET['project_id']) ? $_GET['project_id'] : (isset($_GET['project']) ? $_GET['project'] : 0)));
$project = null;
$initialBudget = 0;
$initialParts = array();

if ($projectId > 0) {
    $stmt = $pdo->prepare("SELECT p.*, bp.bicycle_type AS plan_bicycle_type, bp.bicycle_brand, bp.bicycle_model, bp.build_name, bp.updated_at AS builder_plan_updated_at, b.bicycle_id AS saved_bicycle_id, b.bicycle_name, b.bicycle_type AS saved_bicycle_type, b.brand AS saved_bicycle_brand, b.model AS saved_bicycle_model FROM projects p LEFT JOIN builder_plans bp ON bp.project_id = p.project_id LEFT JOIN bicycles b ON b.bicycle_id = p.bicycle_id AND b.user_id = p.user_id WHERE p.project_id = ? AND p.user_id = ? LIMIT 1");
    $stmt->execute(array($projectId, $userId));
    $project = $stmt->fetch();

    if (!$project) {
        set_flash('error', 'Build plan not found.');
        redirect('bicycles.php');
    }

    $initialBudget = (float)$project['budget_amount'];

    $stmt = $pdo->prepare('SELECT * FROM project_build_parts WHERE project_id = ? ORDER BY component_label');
    $stmt->execute(array($projectId));

    foreach ($stmt->fetchAll() as $part) {
        $compatibility = json_decode((string)$part['compatibility_json'], true);
        $initialParts[$part['component_key']] = array(
            'component_key' => $part['component_key'],
            'component_label' => $part['component_label'],
            'title' => $part['product_title'],
            'brand' => $part['brand'],
            'price' => (float)$part['price'],
            'image' => $part['image_url'],
            'url' => $part['product_url'],
            'source' => $part['source'],
            'item_id' => $part['provider_item_id'],
            'sku_id' => $part['provider_sku_id'],
            'compatibility' => is_array($compatibility) ? $compatibility : array(),
            'compatibility_status' => $part['compatibility_status'],
            'forced_incompatible' => (bool)$part['forced_incompatible']
        );
    }
}

$components = array(
    'frame' => 'Frame',
    'fork' => 'Fork',
    'handlebar' => 'Handlebar',
    'stem' => 'Stem',
    'headset' => 'Headset',
    'grips' => 'Grips',
    'saddle' => 'Saddle',
    'seatpost' => 'Seatpost',
    'seat_clamp' => 'Seat Clamp',
    'wheelset' => 'Wheelset',
    'front_tire' => 'Front Tire',
    'rear_tire' => 'Rear Tire',
    'crankset' => 'Crankset',
    'bottom_bracket' => 'Bottom Bracket',
    'pedals' => 'Pedals',
    'chain' => 'Chain',
    'cassette' => 'Cassette / Rear Cog',
    'shifter' => 'Shifter',
    'front_derailleur' => 'Front Derailleur',
    'rear_derailleur' => 'Rear Derailleur',
    'front_brake' => 'Front Brake',
    'rear_brake' => 'Rear Brake',
    'motor' => 'Electric Motor',
    'battery' => 'Battery',
    'controller' => 'Controller / Display',
    'cargo_rack' => 'Cargo Rack'
);

$bikeTypes = array(
    'Mountain Bike',
    'Road Bike',
    'BMX',
    'Gravel Bike',
    'Hybrid Bike',
    'Touring Bike',
    'Folding Bike',
    'Fat Bike',
    'Track / Fixed Gear',
    'Electric Bike',
    'Cargo Bike',
    'Custom Build'
);

$optionalComponents = array('motor', 'battery', 'controller', 'cargo_rack');
$baseComponents = array_values(array_diff(array_keys($components), $optionalComponents));
$singleSpeedComponents = array_values(array_diff($baseComponents, array('cassette', 'shifter', 'front_derailleur', 'rear_derailleur')));
$bikeComponentMap = array();

foreach ($bikeTypes as $type) $bikeComponentMap[$type] = $baseComponents;

$bikeComponentMap['BMX'] = $singleSpeedComponents;
$bikeComponentMap['Track / Fixed Gear'] = $singleSpeedComponents;
$bikeComponentMap['Electric Bike'] = array_merge($baseComponents, array('motor', 'battery', 'controller'));
$bikeComponentMap['Cargo Bike'] = array_merge($baseComponents, array('cargo_rack'));
$bikeComponentMap['Touring Bike'] = array_merge($baseComponents, array('cargo_rack'));
$bikeComponentMap['Custom Build'] = array_keys($components);

$initial = array(
    'projectId' => $projectId,
    'bicycleId' => isset($project['saved_bicycle_id']) ? (int)$project['saved_bicycle_id'] : 0,
    'bicycleName' => isset($project['bicycle_name']) ? $project['bicycle_name'] : '',
    'projectName' => !empty($project['build_name']) ? $project['build_name'] : (isset($project['project_name']) ? $project['project_name'] : ''),
    'budget' => $initialBudget,
    'bikeType' => !empty($project['plan_bicycle_type']) ? $project['plan_bicycle_type'] : (isset($project['saved_bicycle_type']) ? $project['saved_bicycle_type'] : ''),
    'bikeBrand' => !empty($project['bicycle_brand']) ? $project['bicycle_brand'] : (isset($project['saved_bicycle_brand']) ? $project['saved_bicycle_brand'] : ''),
    'bikeModel' => !empty($project['bicycle_model']) ? $project['bicycle_model'] : (isset($project['saved_bicycle_model']) ? $project['saved_bicycle_model'] : ''),
    'updatedAt' => !empty($project['builder_plan_updated_at']) ? date('c', strtotime($project['builder_plan_updated_at'])) : '',
    'parts' => $initialParts
);

require __DIR__ . '/../includes/header.php';
?>

<div class="builder-wizard builder-studio" id="builderWizard" style="padding-bottom:5rem;">
    <div class="builder-studio-topbar">
        <div class="builder-wizard-heading">
            <div>
                <p class="eyebrow">BICYCLE PLANNING WORKSPACE</p>
                <h1><?= $projectId ? 'Edit Bicycle Plan' : 'Build Your Bicycle' ?></h1>
                <p>Set up your bicycle profile, then build it step by step and find compatible parts.</p>
            </div>
            <div class="builder-heading-actions">
                <button type="button" class="user-guide-trigger" id="startUserGuide">ⓘ How to Use</button>
                <span class="builder-autosave-indicator" id="draftSaveStatus">Draft saved locally</span>
                <a class="builder-exit-link" href="<?= h(url('bicycles.php')) ?>">Back to My Garage</a>
            </div>
        </div>

        <nav class="builder-progress builder-progress--integrated" aria-label="Bicycle build progress">
            <button type="button" class="builder-progress-step active" data-progress="type" aria-current="step"><span class="builder-progress-num">01</span><span class="builder-progress-label">Choose Your Bike</span></button>
            <button type="button" class="builder-progress-step" data-progress="model" disabled><span class="builder-progress-num">02</span><span class="builder-progress-label">Build &amp; Customize</span></button>
            <button type="button" class="builder-progress-step" data-progress="review" disabled><span class="builder-progress-num">03</span><span class="builder-progress-label">Review Your Build</span></button>
            <button type="button" class="builder-progress-step" data-progress="save" disabled><span class="builder-progress-num">04</span><span class="builder-progress-label">Save Your Creation</span></button>
        </nav>

    </div>

    <section class="builder-screen active" id="step-type" data-step="type">
        <div class="builder-section-heading bike-setup-heading">
            <div>
                <p class="builder-eyebrow">STEP 1 OF 4</p>
                <h2>Choose your bicycle</h2>
                <p>Browse the bicycle models, then select one to start your build.</p>
            </div>
        </div>

        <div class="bike-select-carousel" data-guide="builder-bike-type">
            <h3 id="setupBikeTypeName" data-bike-type="<?= h(!empty($initial['bikeType']) ? $initial['bikeType'] : $bikeTypes[0]) ?>"><?= h(!empty($initial['bikeType']) ? strtoupper($initial['bikeType']) : strtoupper($bikeTypes[0])) ?></h3>
            <div class="bike-select-stage">
                <button type="button" class="bike-select-arrow" id="setupBikePrevious" aria-label="Previous bicycle type">‹</button>
                <div class="bike-select-artwork"><svg id="setupBikeSvg" viewBox="0 0 700 390" role="img" aria-label="Bicycle type preview"></svg></div>
                <button type="button" class="bike-select-arrow" id="setupBikeNext" aria-label="Next bicycle type">›</button>
            </div>
            <button type="button" class="builder-primary-button bike-select-confirm" id="confirmBikeType">Select Bicycle</button>
            <p id="bikeSelectionStatus" class="bike-selection-status" role="status" aria-live="polite"></p>
        </div>

        <input type="hidden" id="bikeTypeValue" value="">
        <div class="bike-setup-fields-grid" data-guide="builder-details">
            <label class="bike-setup-field" for="bicycleName"><span>Bicycle name</span><input type="text" id="bicycleName" maxlength="150" placeholder="Example: My Dream Bike"></label>
            <label class="bike-setup-field" for="buildName"><span>Build plan name</span><input type="text" id="buildName" maxlength="150" placeholder="Example: Mountain Bike Upgrade"></label>
            <label class="bike-setup-field" for="bikeBrand"><span>Bicycle brand <small>OPTIONAL</small></span><input type="text" id="bikeBrand" maxlength="120" list="bikeBrandOptions" placeholder="Trek, Giant, Specialized">
                <datalist id="bikeBrandOptions">
                    <option value="Trek"><option value="Giant"><option value="Specialized"><option value="Merida"><option value="Cannondale"><option value="Scott"><option value="Marin"><option value="Canyon"><option value="Polygon"><option value="Santa Cruz">
                </datalist>
            </label>
            <label class="bike-setup-field" for="bikeModel"><span>Bicycle model <small>OPTIONAL</small></span><input type="text" id="bikeModel" maxlength="120" placeholder="Example: Marlin 5"></label>
            <label class="bike-setup-field bike-setup-budget-field" for="targetBudget"><span>Plan budget <small>OPTIONAL</small></span><span class="bike-setup-currency-input"><b aria-hidden="true">₱</b><input type="number" id="targetBudget" min="0" max="9999999999.99" step="0.01" placeholder="15000" inputmode="decimal"></span></label>
        </div>

        <div class="builder-step-actions">
            <span class="builder-note">Your details stay editable. This is a planning tool, not a checkout page.</span>
        </div>
        <p class="builder-message" id="typeMessage" role="status"></p>

        <!-- Bottom box copied from Step 2 (.builder-summary-bar) -->
        <div class="builder-summary-bar builder-summary-bar--type" id="builderSummaryBarType">
            <div class="builder-summary-actions">
                <div class="builder-summary-buttons">
                    <button type="button" class="builder-primary-button bike-setup-continue" id="toBikeModel">Continue to Build <span aria-hidden="true">→</span></button>
                </div>
            </div>
        </div>

    </section>

    <section class="builder-screen" id="step-model" data-step="model" hidden>
        <div class="builder-section-heading builder-model-heading">
            <div>
                <p class="builder-eyebrow">STEP 2 OF 4</p>
                <h2 id="modelTitle">Build &amp; Customize Studio</h2>
                <p id="modelSubtitle">Choose a component, compare real marketplace listings, and see your build update as you go.</p>
            </div>
        </div>

        <div class="builder-workspace" data-guide="builder-model">
            <aside class="component-navigation-panel" aria-label="Bicycle components" data-guide="builder-assembly-stages">
                <div class="component-navigation-heading">
                    <p class="builder-eyebrow">BUILD COMPONENTS</p>
                    <h3 id="assemblyStageTitle">Frame</h3>
                </div>
                <nav id="componentNavigation" class="component-navigation" aria-label="Select a bicycle component"></nav>
            </aside>

            <div class="builder-bike-panel">
                <div class="builder-panel-heading">
                    <h3 id="bikeDiagramLabel">Your 2D Bicycle</h3>
                </div>

                <!-- One build completion indicator -->
                <div class="builder-build-completion" id="buildCompletion" aria-label="Build completion">
                    <div class="build-completion-head">
                        <span class="builder-eyebrow">BUILD COMPLETION</span>
                        <strong id="buildCompletionPercent" aria-live="polite">0%</strong>
                    </div>
                    <div class="build-completion-track" role="progressbar" aria-label="Build completion" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="buildCompletionBarTrack">
                        <span class="build-completion-bar" id="buildCompletionBar"></span>
                    </div>
                    <p class="build-completion-count" id="buildCompletionCount">0 of 0 components selected</p>
                </div>

                <div class="interactive-bike-canvas" data-guide="builder-2d-model">
                    <svg id="interactiveBikeSvg" viewBox="0 0 700 390" class="bike-svg interactive-bike-svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Bicycle visual preview">
                        <defs>
                            <linearGradient id="framePaint" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#25a76b"/><stop offset="1" stop-color="#11613d"/></linearGradient>
                        </defs>
                        <g data-component="front_tire"><circle id="frontTireShape" cx="545" cy="255" r="91" class="bike-wheel-outer"/></g>
                        <g data-component="rear_tire"><circle id="rearTireShape" cx="155" cy="255" r="91" class="bike-wheel-outer"/></g>
                        <g data-component="wheelset">
                            <circle cx="155" cy="255" r="83" class="bike-wheel-inner"/><circle cx="545" cy="255" r="83" class="bike-wheel-inner"/><circle cx="155" cy="255" r="5" class="bike-hub"/><circle cx="545" cy="255" r="5" class="bike-hub"/>
                            <g class="bike-spokes"><path d="M155 164 V346 M64 255 H246 M91 191 L219 319 M91 319 L219 191"/><path d="M545 164 V346 M454 255 H636 M481 191 L609 319 M481 319 L609 191"/></g>
                        </g>
                        <g data-component="frame" class="bike-component-drawing">
                            <path id="bikeFrameShape" d="M155 255 L285 255 L235 125 L155 255 M285 255 L390 125 L545 255 L285 255 M235 125 L390 125" class="bike-frame-line"/>
                            <circle id="bikeHinge" cx="320" cy="190" r="11" class="bike-hinge" style="display:none"/>
                        </g>
                        <g data-component="fork" class="bike-component-drawing"><path id="bikeForkShape" d="M390 125 L545 255" class="bike-fork-line"/><path id="bikeSuspension" d="M405 145 L525 245" class="bike-suspension-line" style="display:none"/></g>
                        <g data-component="stem" class="bike-component-drawing"><path id="bikeStemShape" d="M390 125 L420 89 L455 89" class="bike-stem-line"/></g>
                        <g data-component="handlebar" class="bike-component-drawing"><path id="bikeHandlebarShape" d="M455 89 L610 108" class="bike-handlebar-line"/></g>
                        <g data-component="headset" class="bike-component-drawing"><circle cx="390" cy="125" r="10" class="bike-detail-shape"/></g>
                        <g data-component="grips" class="bike-component-drawing"><path d="M455 89 L443 87 M610 108 L623 110" class="bike-detail-line"/></g>
                        <g data-component="seatpost" class="bike-component-drawing"><path d="M235 125 L235 102" class="bike-seatpost-line"/></g>
                        <g data-component="saddle" class="bike-component-drawing"><path d="M195 102 L260 102" class="bike-saddle-line"/></g>
                        <g data-component="bottom_bracket" class="bike-component-drawing"><circle cx="285" cy="255" r="12" class="bike-detail-shape"/></g>
                        <g data-component="crankset" class="bike-component-drawing"><circle cx="285" cy="255" r="19" class="bike-crank-ring"/><path d="M285 255 L328 292" class="bike-crank-arm"/></g>
                        <g data-component="pedals" class="bike-component-drawing"><path d="M320 292 L343 292" class="bike-detail-line"/></g>
                        <g data-component="chain" class="bike-component-drawing"><path d="M315 255 L155 255" class="bike-chain-line"/></g>
                        <g data-component="cassette" class="bike-component-drawing"><circle cx="155" cy="255" r="18" class="bike-detail-shape"/></g>
                        <g data-component="shifter" class="bike-component-drawing"><rect x="585" y="94" width="13" height="8" rx="3" class="bike-detail-shape"/></g>
                        <g data-component="front_derailleur" class="bike-component-drawing"><path d="M325 245 L345 240 L350 255" class="bike-derailleur-line"/></g>
                        <g data-component="rear_derailleur" class="bike-component-drawing"><path d="M155 255 L175 281 L160 300" class="bike-derailleur-line"/></g>
                        <g data-component="front_brake" class="bike-component-drawing"><path d="M535 181 L550 181" class="bike-brake-line"/></g>
                        <g data-component="rear_brake" class="bike-component-drawing"><path d="M145 181 L160 181" class="bike-brake-line"/></g>
                        <g data-component="motor" class="bike-component-drawing"><circle cx="285" cy="225" r="20" class="bike-detail-shape"/></g>
                        <g data-component="battery" class="bike-component-drawing"><rect x="305" y="150" width="26" height="75" rx="6" class="bike-detail-shape"/></g>
                        <g data-component="controller" class="bike-component-drawing"><rect x="590" y="78" width="18" height="10" rx="3" class="bike-detail-shape"/></g>
                        <g data-component="cargo_rack" class="bike-component-drawing"><path d="M92 145 L210 145 L220 160 M110 145 L110 175" class="bike-detail-line"/></g>
                        <g id="styleTouring" class="bike-style-detail" style="display:none"><path d="M90 145 H225 M105 145 V190 H145 V145 M180 145 V190 H220 V145" class="bike-rack-line"/><path d="M105 150 H145 V188 H105 Z M180 150 H220 V188 H180 Z" class="bike-pannier"/></g>
                        <g id="styleCargo" class="bike-style-detail" style="display:none"><path d="M385 125 L500 125 L530 180 L405 180 Z" class="bike-cargo-box"/><path d="M395 135 H490 M405 170 H520" class="bike-rack-line"/></g>
                        <g id="styleElectric" class="bike-style-detail" style="display:none"><rect x="300" y="155" width="38" height="78" rx="7" class="bike-electric-battery"/><circle cx="285" cy="225" r="23" class="bike-electric-motor"/><path d="M315 165 V220" class="bike-electric-detail"/></g>
                        <g id="styleBmx" class="bike-style-detail" style="display:none"><path d="M455 78 V55 M435 55 H475" class="bike-bmx-bar"/></g>
                        <g id="styleTrack" class="bike-style-detail" style="display:none"><path d="M155 255 L285 255" class="bike-track-chain"/></g>

                    </svg>
                </div>

            </div>

            <aside class="component-customizer-panel" id="componentCustomizerPanel" aria-label="Part customization">
                <button type="button" class="customizer-drawer-toggle" id="customizerDrawerToggle" aria-expanded="false" aria-controls="componentCustomizerContent">
                    <span id="customizerToggleTitle">Choose a component to find parts</span><span aria-hidden="true">⌃</span>
                </button>
                <div id="componentCustomizerContent" class="component-customizer-content"></div>
            </aside>
        </div>
        <div class="builder-summary-bar" id="builderSummaryBar">
            <button type="button" class="builder-secondary-button" id="backToBikeType">← Previous</button>
            <details class="builder-live-summary builder-summary-details" id="builderLiveSummary">
                <summary class="builder-summary-heading">
                    <span class="builder-summary-title">Build Summary</span>
                    <strong id="liveSelectedCount">0 parts</strong>
                    <span class="builder-summary-current" id="builderSummaryCurrent">No component selected</span>
                    <span class="builder-summary-inline"><span>Parts cost</span><strong id="modelPartTotal">₱0.00</strong></span>
                    <span class="builder-summary-inline"><span>Remaining</span><strong id="modelBudgetRemaining">Not set</strong></span>
                </summary>
                <div class="builder-summary-metrics">
                    <div class="builder-summary-metric"><span>Original budget</span><strong id="modelTargetBudget">Not set</strong></div>
                </div>
                <div id="modelSelectedParts" class="model-selected-parts builder-selected-list" aria-live="polite"></div>
            </details>
            <p id="modelMessage" class="builder-message" role="status" aria-live="polite"></p>
            <button type="button" class="builder-primary-button" id="toReviewFromModel">Next Step <span aria-hidden="true">→</span></button>
        </div>

    </section>

    <section class="component-customizer-source" id="step-search" hidden>
        <div class="parts-catalog-heading">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 8H6"></path>
                <circle cx="10" cy="21" r="1"></circle>
                <circle cx="18" cy="21" r="1"></circle>
            </svg>
            <div>
                <p class="builder-eyebrow">PARTS CATALOG</p>
                <h2 class="parts-catalog-selected">Selected Component: <span id="searchSelectedComponent">Bicycle Parts</span></h2>
                <p class="parts-catalog-component-title"><span id="searchComponentTitle">Bicycle Parts</span></p>
                <p id="customizerDescription">Choose a compatible part for your bike.</p>
            </div>
        </div>

        <p class="marketplace-connection-note catalog-marketplace-note" id="marketplaceConnectionNote" role="status">Checking marketplace connection...</p>

        <form id="builderSearchForm" class="builder-live-search-form" data-guide="builder-search">
            <div class="builder-search-keyword-field" data-guide="builder-search-keyword">
                <div class="builder-search-input-group">
                    <input type="search" id="productKeyword" placeholder="Search for parts..." aria-label="Search parts" autocomplete="off">
                    <button type="submit" class="builder-search-submit" aria-label="Search marketplace listings" title="Search">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="10.8" cy="10.8" r="6.8"></circle>
                            <path d="m16 16 5 5"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="parts-catalog-filter-row marketplace-filter" data-guide="builder-search-filter">
                <button type="button" class="marketplace-filter-toggle" id="filterToggle" aria-expanded="false" aria-controls="filterPanel">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16M7 12h10M10 19h4"></path></svg>
                    <span>Filter</span>
                </button>

                <div id="filterPanel" class="marketplace-filter-panel" hidden>
                    <section class="filter-group" aria-label="Brand Filter">
                        <h4>Brand Filter</h4>
                        <div class="brand-options" role="group" aria-label="Filter parts by brand">
                            <button type="button" class="is-active" data-brand-filter="" aria-pressed="true">All Brands</button>
                            <button type="button" data-brand-filter="RockShox" aria-pressed="false">RockShox</button>
                            <button type="button" data-brand-filter="FOX" aria-pressed="false">FOX</button>
                            <button type="button" data-brand-filter="SR Suntour" aria-pressed="false">SR Suntour</button>
                        </div>
                        <label for="productBrand">Search brand</label>
                        <input type="text" id="productBrand" list="productBrandOptions" placeholder="Type a brand name">
                        <datalist id="productBrandOptions">
                            <option value="Shimano">
                            <option value="SRAM">
                            <option value="Prowheel">
                            <option value="RaceFace">
                            <option value="Truvativ">
                            <option value="Maxxis">
                            <option value="Schwalbe">
                            <option value="Continental">
                            <option value="Kenda">
                            <option value="RockShox">
                            <option value="Fox">
                            <option value="Zoom">
                        </datalist>
                    </section>

                    <section class="filter-group" aria-label="Price Range">
                        <h4>Price Range</h4>
                        <div class="builder-price-filter-fields">
                            <label for="budgetMin">
                                <span>Minimum</span>
                                <span class="builder-price-input"><b aria-hidden="true">₱</b><input type="number" id="budgetMin" min="0" step="0.01" placeholder="0" inputmode="decimal"></span>
                            </label>
                            <label for="budgetMax">
                                <span>Maximum</span>
                                <span class="builder-price-input"><b aria-hidden="true">₱</b><input type="number" id="budgetMax" min="0" step="0.01" placeholder="No limit" inputmode="decimal"></span>
                            </label>
                        </div>
                    </section>

                    <div class="builder-price-filter-actions filter-actions">
                        <button type="button" class="builder-primary-button" id="applyPriceFilter">Apply Filters</button>
                        <button type="button" class="builder-secondary-button" id="clearPriceFilter">Clear Filters</button>
                    </div>
                </div>
            </div>
        </form>

        <div class="compatibility-filter-banner" id="compatibilityFilterBanner" hidden>
            <span id="compatibilityFilterMessage"></span>
            <label><input type="checkbox" id="showAllSizesAnyway"> Show all results anyway</label>
        </div>

        <p class="builder-results-count" id="builderResultsCount" role="status" hidden></p>

        <section class="product-comparison" id="productComparison" aria-label="Product comparison" hidden></section>
        <div id="builderMessage" class="builder-search-status" role="status" aria-live="polite"></div>
        <div id="builderResults" class="builder-product-results" data-guide="builder-results"></div>
        <button type="button" class="builder-load-more" id="loadMoreResults" hidden>Load More</button>
    </section>

    <div class="builder-confirm-backdrop" id="productConfirmDialog" hidden>
        <section class="builder-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="productConfirmTitle" aria-describedby="productConfirmDescription">
            <div class="builder-section-heading">
                <div>
                    <p class="builder-eyebrow">REVIEW PART</p>
                    <h2 id="productConfirmTitle">Confirm Your Selected Part</h2>
                    <p id="productConfirmDescription">Review this listing and any fit warnings before adding it to your build.</p>
                </div>
            </div>
            <div id="confirmProductCard" class="confirm-product-card" data-guide="builder-confirm"></div>
            <div class="budget-confirmation-warning" id="budgetConfirmationWarning" role="alert" hidden>
                <h3>Over your remaining budget</h3>
                <p id="budgetConfirmationMessage"></p>
                <div class="budget-confirmation-actions">
                    <button type="button" class="builder-warning-button" id="budgetContinueAnyway">Continue Anyway</button>
                    <button type="button" class="builder-secondary-button" id="budgetChooseAnother">Choose Another Part</button>
                </div>
            </div>
            <div id="compatibilityWarning" class="compatibility-warning" hidden>
                <h3>⚠️ Let's Check That Fit First!</h3>
                <p>This part may not match something already selected on your bicycle.</p>
                <p id="compatibilityBudgetGateMessage" class="compatibility-budget-gate-message" hidden></p>
                <ul id="compatibilityWarningList"></ul>
                <button type="button" class="builder-secondary-button" id="findCompatibleParts">Find Compatible Alternatives</button>
                <button type="button" class="builder-warning-button" id="addAnyway">Add Anyway — Mark for Fit Review</button>
            </div>
            <div class="builder-step-actions" data-guide="builder-confirm-actions">
                <button type="button" class="builder-secondary-button" id="cancelProductSelection">Cancel</button>
                <button type="button" class="builder-primary-button" id="confirmAddProduct">Add to My Bike</button>
            </div>
        </section>
    </div>

    <section class="builder-screen" id="step-review" data-step="review" data-guide="builder-review" hidden>
        <div class="builder-section-heading">
            <div>
                <p class="builder-eyebrow">STEP 3 OF 4</p>
                <h2>Review Your Bicycle Plan</h2>
                <p>Check your selected products and estimated total before saving.</p>
            </div>
        </div>
        <div class="builder-review-summary" data-guide="builder-review-summary">
            <div><span>Bicycle Type</span><strong id="reviewBikeType">Not selected</strong></div>
            <div><span>Plan Budget</span><strong id="reviewBudget">₱0.00</strong></div>
            <div><span>Estimated Parts Total</span><strong id="reviewTotal">₱0.00</strong></div>
            <div><span>Remaining Budget</span><strong id="reviewRemaining">₱0.00</strong></div>
        </div>
        <div class="builder-review-heading">
            <h3>Selected Bicycle Parts</h3>
            <span id="reviewPartCount">0 parts</span>
        </div>
        <div id="reviewPartsList" class="builder-review-parts"></div>
        <p id="reviewBudgetMessage" class="builder-budget-message"></p>

        <!-- Bottom box copied from Step 2 (.builder-summary-bar) -->
        <div class="builder-summary-bar builder-summary-bar--review" id="builderSummaryBarReview">
            <details class="builder-live-summary builder-summary-details" id="builderLiveSummaryReview">
                <summary class="builder-summary-heading">
                    <span class="builder-summary-title">Build Summary</span>
                    <strong id="reviewPartCountSummary">0 parts</strong>
                </summary>
            </details>
            <div class="builder-summary-actions">
                <div class="builder-summary-buttons">
                    <button type="button" class="builder-secondary-button" id="backToModelFromReview">← Continue Building</button>
                    <button type="button" class="builder-primary-button" id="toSaveCreation">Continue to Save <span aria-hidden="true">→</span></button>
                </div>
            </div>
        </div>

    </section>

    <section class="builder-screen builder-final-step" id="step-save" data-step="save" hidden>
        <div class="builder-section-heading final-step-heading">
            <div>
                <p class="builder-eyebrow">STEP 4 OF 4</p>
                <h2>Build Review &amp; Save</h2>
                <p>Check every selected part, confirm compatibility, then save this plan to My Garage. This is a planning record, not a checkout.</p>
            </div>

        </div>

        <section class="final-overview" aria-labelledby="finalOverviewTitle">
            <div class="final-overview-art">
                <span class="final-art-chip" id="finalBikeTypeChip">Bicycle</span>
                <svg id="finalBikePreviewSvg" class="final-bike-preview-svg" viewBox="0 0 700 390" role="img" aria-label="Bicycle build preview"></svg>
            </div>
            <div class="final-overview-details">
                <p class="builder-eyebrow" id="finalOverviewTitle">BUILD OVERVIEW</p>
                <h3 id="saveBicycleName">Not named</h3>
                <p class="final-build-name" id="saveBuildName">Not named</p>
                <dl class="final-facts">
                    <div><dt>Bicycle type</dt><dd id="saveBikeType">Not selected</dd></div>
                    <div><dt>Brand / model</dt><dd id="finalBikeBrandModel">Not provided</dd></div>
                    <div><dt>Selected parts</dt><dd id="savePartCount">0 parts</dd></div>
                    <div><dt>Compatibility</dt><dd id="finalOverviewCompatibility">No parts selected</dd></div>
                </dl>
                <button type="button" class="final-text-button" id="finalEditSelections">Edit selections in Step 3</button>
            </div>
        </section>

        <div class="final-layout">
            <div class="final-main">
                <section class="final-panel" aria-labelledby="finalPartsTitle">
                    <div class="final-panel-head">
                        <div><p class="builder-eyebrow">SELECTED PARTS</p><h3 id="finalPartsTitle">Selected Parts Review</h3></div>
                        <span class="final-count" id="finalPartsCount">0 parts</span>
                    </div>
                    <div class="final-parts-review-scroll">
                        <div id="finalPartsGroups" class="final-parts-groups"></div>
                    </div>
                </section>
            </div>

            <aside class="final-side">
                <section class="final-panel final-budget-panel" aria-labelledby="finalBudgetTitle">
                    <div class="final-panel-head"><div><p class="builder-eyebrow">BUDGET</p><h3 id="finalBudgetTitle">Budget Summary</h3></div></div>
                    <dl class="final-budget-grid">
                        <div><dt>Parts selected</dt><dd id="finalBudgetPartCount">0</dd></div>
                        <div><dt>Estimated parts total</dt><dd id="saveBuildTotal">₱0.00</dd></div>
                        <div><dt>Plan budget</dt><dd id="finalBudgetAmount">No budget set</dd></div>
                        <div><dt>Budget remaining</dt><dd id="saveBudgetRemaining">Not set</dd></div>
                    </dl>
                    <div class="final-budget-track" aria-hidden="true"><span id="finalBudgetBar"></span></div>
                    <p class="final-budget-note" id="finalBudgetMessage"></p>
                </section>
            </aside>
        </div>

        <div class="builder-step-actions final-step-actions">
            <button type="button" class="builder-secondary-button" id="backToReviewFromSave">← Back to Review</button>
            <button type="button" class="builder-secondary-button" id="cancelEditButton" hidden>Cancel</button>
        </div>

        <!-- Bottom box copied from Step 2 (.builder-summary-bar) -->
        <div class="builder-summary-bar builder-summary-bar--save" id="builderSummaryBarSave">
            <div class="builder-summary-actions">
                <p class="builder-message final-save-message" id="savePlanMessage" role="status" aria-live="polite"></p>
                <div class="builder-summary-buttons">
                    <button type="button" class="builder-secondary-button" id="finalChangeSelections">← Change Selections</button>
                    <button type="button" class="builder-primary-button final-save-button" id="savePlanButton" data-guide="builder-save">Save Build to My Garage</button>
                </div>
            </div>
        </div>
    </section>

</div>

<style>
.builder-search-selected{display:flex;align-items:center;gap:10px;width:max-content;max-width:100%;padding:9px 13px;margin:10px 0 12px;border-radius:9px;background:rgba(21,55,80,.72);border:1px solid rgba(154,194,220,.2)}
.builder-search-selected span{color:#a9bfd0;font-size:12px}
.builder-search-selected strong{color:#eaf4fa;font-size:13px}
.builder-live-search-form{display:flex;flex-direction:column;gap:11px;width:100%;max-width:780px;padding:14px;box-sizing:border-box;background:rgba(17,48,72,.78);border:1px solid rgba(154,194,220,.18);border-radius:13px}
.builder-search-toolbar{display:grid;grid-template-columns:minmax(0,1fr) 180px;align-items:end;gap:12px;width:100%}
.builder-search-keyword-field,.builder-search-mode-field{display:flex;flex-direction:column;gap:7px;min-width:0}
.builder-search-keyword-field>label,.builder-search-mode-field>label{color:#d8e8f2;font-size:12px;font-weight:700}
.builder-search-input-group{display:flex;align-items:stretch;gap:7px;width:100%}
.builder-search-input-group input,.builder-search-mode-field select{width:100%;height:42px;min-width:0;padding:8px 11px;box-sizing:border-box;border:1px solid rgba(154,194,220,.25);border-radius:8px;background:#102d47;color:#f1f8fc;font-size:13px}
.builder-search-input-group input::placeholder{color:#91adbf}
.builder-search-mode-field select{appearance:none;-webkit-appearance:none;padding-right:36px;background-image:linear-gradient(45deg,transparent 50%,#a9cbd6 50%),linear-gradient(135deg,#a9cbd6 50%,transparent 50%);background-position:calc(100% - 17px) 19px,calc(100% - 12px) 19px;background-size:5px 5px,5px 5px;background-repeat:no-repeat;cursor:pointer}
.builder-search-submit{display:flex;align-items:center;justify-content:center;flex:0 0 44px;width:44px;height:44px;min-height:44px;padding:0;border:0;border-radius:8px;background:#08b9d0;color:#08243b;cursor:pointer}
.builder-search-submit:hover{background:#36d0df}
.builder-search-submit svg{width:21px;height:21px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.builder-search-filter-fields{display:grid;grid-template-columns:minmax(0,1fr);gap:8px}
.builder-search-filter-fields .builder-filter-panel{display:grid;grid-template-columns:125px minmax(0,1fr);align-items:center;gap:8px 12px;min-width:0;margin:0;padding:11px 13px;background:rgba(17,48,72,.72);border:1px solid rgba(154,194,220,.16);border-radius:9px}
.builder-search-filter-fields #brandFilterPanel[hidden],.builder-search-filter-fields #budgetFilterPanel[hidden]{display:none!important}
.builder-search-filter-fields label{color:#d8e8f2;font-size:12px;font-weight:700}
.builder-search-filter-fields input,.builder-search-filter-fields select{width:100%;height:42px;min-width:0;padding:8px 11px;box-sizing:border-box;border:1px solid rgba(154,194,220,.25);border-radius:8px;background:#102d47;color:#f1f8fc;font-size:12px}
.builder-search-filter-fields select{appearance:none;-webkit-appearance:none;padding-right:34px;background-image:linear-gradient(45deg,transparent 50%,#a9cbd6 50%),linear-gradient(135deg,#a9cbd6 50%,transparent 50%);background-position:calc(100% - 17px) 16px,calc(100% - 12px) 16px;background-size:5px 5px,5px 5px;background-repeat:no-repeat;cursor:pointer}
.builder-search-filter-fields #brandFilterPanel p{grid-column:2;margin:0;color:#9bb8c8;font-size:10px}
.builder-search-filter-fields #budgetFilterPanel label[hidden],.builder-search-filter-fields #budgetFilterPanel input[hidden]{display:none!important}
.builder-filter-tabs[hidden]{display:none!important}
#builderResultsToolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:13px 0 9px;padding:10px 12px;background:rgba(17,48,72,.58);border:1px solid rgba(154,194,220,.14);border-radius:9px}
#builderResultsToolbar label{display:flex;align-items:center;gap:10px;color:#d8e8f2;font-size:12px;font-weight:700}
#productSort{min-width:190px;height:40px;padding:7px 32px 7px 10px;border:1px solid rgba(154,194,220,.25);border-radius:8px;background:#102d47;color:#f1f8fc;font-size:12px;cursor:pointer}
@media(max-width:650px){
    .builder-search-toolbar{grid-template-columns:minmax(0,1fr) 125px;gap:8px}
    .builder-live-search-form{padding:11px}
    .builder-search-filter-fields .builder-filter-panel{grid-template-columns:1fr;gap:7px}
    .builder-search-filter-fields #brandFilterPanel p{grid-column:1}
    #builderResultsToolbar{align-items:stretch;flex-direction:column}
    #builderResultsToolbar label{align-items:stretch;flex-direction:column}
    #productSort{width:100%}
}
@media(max-width:390px){
    .builder-search-toolbar{grid-template-columns:minmax(0,1fr) 112px;gap:7px}
    .builder-search-mode-field select{font-size:12px;padding-left:8px}
    .builder-search-submit{flex-basis:43px;width:43px}
}
</style>

<script>
window.BICYCLE_BUILDER = <?= json_encode(array(
    'projectId' => $projectId,
    'userId' => $userId,
    'csrfToken' => csrf_token(),
    'dashboardUrl' => url('bicycles.php'),
    'components' => $components,
    'bikeTypes' => $bikeTypes,
    'bikeComponentMap' => $bikeComponentMap,
    'initial' => $initial
), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
</script>

<script src="<?= h(url('assets/js/builder.js')) ?>?v=<?= h($builderScriptVersion) ?>"></script>
<script src="<?= h(url('assets/js/bicycle-model.js')) ?>?v=<?= h($modelScriptVersion) ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
