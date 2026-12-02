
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
$bicycles = array();

$stmt = $pdo->prepare('SELECT bicycle_id, bicycle_name, bicycle_type, brand, model FROM bicycles WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute(array($userId));
$bicycles = $stmt->fetchAll();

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

$markers = array(
    'frame' => array(315, 190),
    'fork' => array(475, 190),
    'handlebar' => array(565, 91),
    'stem' => array(455, 119),
    'headset' => array(428, 142),
    'grips' => array(625, 105),
    'saddle' => array(225, 100),
    'seatpost' => array(245, 150),
    'seat_clamp' => array(264, 134),
    'wheelset' => array(545, 300),
    'front_tire' => array(565, 205),
    'rear_tire' => array(135, 205),
    'crankset' => array(315, 260),
    'bottom_bracket' => array(270, 242),
    'pedals' => array(360, 295),
    'chain' => array(390, 275),
    'cassette' => array(175, 278),
    'shifter' => array(600, 125),
    'front_derailleur' => array(350, 235),
    'rear_derailleur' => array(185, 310),
    'front_brake' => array(535, 185),
    'rear_brake' => array(165, 185)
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

<div class="builder-wizard" id="builderWizard">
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

    <div class="builder-progress">
        <div class="builder-progress-step active" data-progress="type"><span>1</span> Bike</div>
        <div class="builder-progress-step" data-progress="model"><span>2</span> Build</div>
        <div class="builder-progress-step" data-progress="search"><span>3</span> Find Parts</div>
        <div class="builder-progress-step" data-progress="confirm"><span>4</span> Confirm</div>
        <div class="builder-progress-step" data-progress="review"><span>5</span> Save</div>
    </div>

    <section class="builder-screen active" id="step-type" data-step="type">
        <div class="builder-section-heading bike-setup-heading">
            <div>
                <p class="builder-eyebrow">STEP 1 OF 5</p>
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
            <div class="bike-select-saved">
                <label for="savedBicycle">Saved bicycle (optional)</label>
                <select id="savedBicycle" data-guide="builder-existing-bike">
                    <option value="">Create a new bicycle build</option>
                    <?php foreach ($bicycles as $bicycle): ?>
                        <option value="<?= (int)$bicycle['bicycle_id'] ?>" data-type="<?= h($bicycle['bicycle_type']) ?>" data-brand="<?= h($bicycle['brand']) ?>" data-model="<?= h($bicycle['model']) ?>" data-name="<?= h($bicycle['bicycle_name']) ?>" <?= isset($initial['bicycleId']) && $initial['bicycleId'] == $bicycle['bicycle_id'] ? 'selected' : '' ?>><?= h($bicycle['bicycle_name']) ?> · <?= h($bicycle['bicycle_type']) ?><?= !empty($bicycle['brand']) ? ' · ' . h($bicycle['brand']) : '' ?><?= !empty($bicycle['model']) ? ' ' . h($bicycle['model']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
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
            <button type="button" class="builder-primary-button bike-setup-continue" id="toBikeModel">Continue to Build <span aria-hidden="true">→</span></button>
        </div>
        <p class="builder-message" id="typeMessage" role="status"></p>
    </section>

    <section class="builder-screen" id="step-model" data-step="model" hidden>
        <div class="builder-section-heading builder-model-heading">
            <div>
                <p class="builder-eyebrow">STEP 2 OF 5</p>
                <h2 id="modelTitle">Build your bicycle</h2>
                <p>Assemble your bicycle one stage at a time. Choose a part to preview it on the 2D model.</p>
            </div>
            <div class="builder-model-heading-actions">
                <div class="builder-type-chip" id="selectedBikeType"></div>
                <a class="builder-model-top-link" href="<?= h(url('bicycles.php')) ?>">My Builds</a>
                <button type="button" class="builder-primary-button" id="modelSavePlan">Save Plan</button>
            </div>
        </div>

        <div class="builder-workspace" data-guide="builder-model">
            <section class="assembly-stage-panel" aria-label="Bicycle assembly stages" data-guide="builder-assembly-stages">
                <div class="assembly-stage-heading">
                    <div>
                        <p class="builder-eyebrow">2D ASSEMBLY GUIDE</p>
                        <h3 id="assemblyStageTitle">Frame</h3>
                        <p id="assemblyStageDescription">Start with a frame that matches your bicycle type.</p>
                    </div>
                </div>
                <div class="assembly-stage-progress-row">
                    <span id="assemblyStageCount" aria-live="polite">Stage 1 of 10</span>
                    <span id="assemblyStageSelectionStatus" role="status" aria-live="polite">Required component not selected</span>
                </div>
                <progress id="assemblyStageProgress" max="10" value="1" aria-label="Assembly stage progress">1 of 10</progress>
                <div id="assemblyStageNavigation" class="assembly-stage-navigation" role="group" aria-label="Choose an assembly stage"></div>
                <div id="assemblyComponentChoices" class="assembly-component-choices" role="group" aria-label="Choose a component to find parts"></div>
            </section>

            <div class="builder-bike-panel">
                <div class="builder-panel-heading">
                    <h3 id="bikeDiagramLabel">Your 2D Bicycle</h3>
                </div>

                <div class="interactive-bike-canvas" data-guide="builder-2d-model">
                    <svg id="interactiveBikeSvg" viewBox="0 0 700 390" class="bike-svg interactive-bike-svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Interactive bicycle model">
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

                        <?php foreach ($markers as $key => $position): ?>
                            <g class="bike-part-marker" data-component="<?= h($key) ?>" tabindex="0" role="button" aria-label="Choose <?= h($components[$key]) ?>" transform="translate(<?= (int)$position[0] ?> <?= (int)$position[1] ?>)">
                                <circle class="bike-marker-circle" cx="0" cy="0" r="13"/>
                                <text class="bike-marker-text" x="0" y="4"><?= h(strtoupper(substr($components[$key], 0, 1))) ?></text>
                                <circle class="bike-marker-warning" cx="12" cy="-12" r="7"/>
                                <text class="bike-marker-warning-text" x="12" y="-9">!</text>
                                <title><?= h($components[$key]) ?></title>
                            </g>
                        <?php endforeach; ?>
                    </svg>
                </div>

            </div>

            <aside class="builder-side-panel">
                <div class="assembly-review-heading">
                    <h3>Review Build</h3>
                    <span id="modelSelectedCount" class="builder-selected-count">0 parts</span>
                </div>
                <p class="builder-hint">Your selected components and estimated prices update here.</p>
                <div id="modelSelectedParts" class="model-selected-parts" aria-live="polite"></div>
                <div class="builder-side-total"><span>Estimated Total</span><strong id="modelSideTotal">₱0.00</strong></div>
                <button type="button" class="builder-primary-button builder-full-button" id="toReviewFromModel">Review Build</button>
            </aside>
        </div>
        <div class="builder-model-actions">
            <button type="button" class="builder-secondary-button" id="backToBikeType">← Previous</button>
            <p id="modelMessage" class="builder-message" role="status" aria-live="polite"></p>
            <div class="builder-model-next-actions">
                <button type="button" class="builder-secondary-button" id="assemblyPrevious" aria-label="Previous assembly stage">Previous Stage</button>
                <button type="button" class="builder-primary-button" id="assemblyNext" aria-label="Next assembly stage" aria-describedby="assemblyStageSelectionStatus">Next Stage</button>
            </div>
        </div>
    </section>

    <section class="builder-screen" id="step-search" data-step="search" hidden>
        <div class="builder-section-heading">
            <div>
                <p class="builder-eyebrow">STEP 3 OF 5</p>
                <h2>Find Your <span id="searchComponentTitle">Bicycle Part</span></h2>
                <p>Search marketplace listings, then compare the item and its listed price. The website does not purchase items.</p>
            </div>
            <button type="button" class="builder-secondary-button" id="backToModelFromSearch">← Back to 2D Bike</button>
        </div>

        <div class="selected-component-box builder-search-selected">
            <span>Selected Component</span>
            <strong id="searchSelectedComponent">None selected</strong>
        </div>

        <p class="marketplace-connection-note" id="marketplaceConnectionNote" role="status">Checking marketplace connection...</p>

        <form id="builderSearchForm" class="builder-live-search-form" data-guide="builder-search">
            <div class="builder-search-toolbar">
                <div class="builder-search-keyword-field" data-guide="builder-search-keyword">
                    <label for="productKeyword">Search Bicycle Parts</label>
                    <div class="builder-search-input-group">
                        <input type="search" id="productKeyword" placeholder="Example: Aluminum, Hydraulic, 31.8mm" autocomplete="off">
                        <button type="submit" class="builder-search-submit" aria-label="Search marketplace listings" title="Search">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="10.8" cy="10.8" r="6.8"></circle>
                                <path d="m16 16 5 5"></path>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="builder-search-mode-field" data-guide="builder-search-filter">
                    <label for="searchFilterMode">Search By</label>
                    <select id="searchFilterMode">
                        <option value="brand">Brand</option>
                        <option value="budget">Budget</option>
                    </select>
                </div>
            </div>

            <div class="builder-search-filter-fields">
                <div id="brandFilterPanel" class="builder-filter-panel">
                    <label for="productBrand">Brand Name</label>
                    <input type="text" id="productBrand" list="productBrandOptions" placeholder="Example: Shimano, SRAM, Prowheel">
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
                    <p class="builder-hint">Type a brand name or choose a suggestion.</p>
                </div>

                <div id="budgetFilterPanel" class="builder-filter-panel" hidden>
                    <label for="budgetPreset">Maximum Price</label>
                    <select id="budgetPreset">
                        <option value="300">Below ₱300</option>
                        <option value="500" selected>Below ₱500</option>
                        <option value="1000">Below ₱1,000</option>
                        <option value="2000">Below ₱2,000</option>
                        <option value="5000">Below ₱5,000</option>
                        <option value="custom">Custom Budget</option>
                        <option value="any">Any Price</option>
                    </select>
                    <label for="customBudget" id="customBudgetLabel" hidden>Enter Maximum Price (₱)</label>
                    <input type="number" id="customBudget" min="1" step="0.01" placeholder="Example: 750" hidden>
                </div>
            </div>

            <div class="builder-filter-tabs" hidden>
                <button type="button" data-filter-mode="brand" class="active">Search by Brand</button>
                <button type="button" data-filter-mode="budget">Search by Budget</button>
            </div>
        </form>

        <div class="compatibility-filter-banner" id="compatibilityFilterBanner" hidden>
            <span id="compatibilityFilterMessage"></span>
            <label><input type="checkbox" id="showAllSizesAnyway"> Show all results anyway</label>
        </div>

        <div class="builder-results-toolbar" id="builderResultsToolbar" hidden>
            <label for="productSort">
                Price Order
                <select id="productSort">
                    <option value="price_low">Lowest Price First</option>
                    <option value="price_high">Highest Price First</option>
                </select>
            </label>
            <button type="button" class="builder-secondary-button" id="loadMoreResults" hidden>Load More Results</button>
        </div>

        <div id="builderMessage" class="builder-search-status" role="status" aria-live="polite"></div>
        <div id="builderResults" class="builder-product-results" data-guide="builder-results"></div>
    </section>

    <section class="builder-screen" id="step-confirm" data-step="confirm" hidden>
        <div class="builder-section-heading">
            <div>
                <p class="builder-eyebrow">STEP 4 OF 5</p>
                <h2>Confirm Your Selected Part</h2>
                <p>Review this listing before adding its estimated price to your plan.</p>
            </div>
        </div>
        <div id="confirmProductCard" class="confirm-product-card" data-guide="builder-confirm"></div>
        <div id="compatibilityWarning" class="compatibility-warning" hidden>
            <h3>⚠️ Let's Check That Fit First!</h3>
            <p>This part may not match something already selected on your bicycle.</p>
            <ul id="compatibilityWarningList"></ul>
            <button type="button" class="builder-secondary-button" id="findCompatibleParts">Find Compatible Alternatives</button>
            <button type="button" class="builder-warning-button" id="addAnyway">Add Anyway — Mark for Fit Review</button>
        </div>
        <div id="compatibilityReviewNote" class="compatibility-review-note" hidden>
            <strong>Specifications Not Verified</strong>
            <p>We couldn't verify all fit details for this listing. Check the product specifications before adding it.</p>
        </div>
        <div class="builder-step-actions" data-guide="builder-confirm-actions">
            <button type="button" class="builder-secondary-button" id="cancelProductSelection">Cancel</button>
            <button type="button" class="builder-primary-button" id="confirmAddProduct">Add to My Bike</button>
        </div>
    </section>

    <section class="builder-screen" id="step-review" data-step="review" data-guide="builder-review" hidden>
        <div class="builder-section-heading">
            <div>
                <p class="builder-eyebrow">STEP 5 OF 5</p>
                <h2>Review Your Bicycle Plan</h2>
                <p>Check your selected products and estimated total before saving.</p>
            </div>
            <button type="button" class="builder-secondary-button" id="backToModelFromReview">← Continue Building</button>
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
        <p class="builder-message" id="savePlanMessage" role="status"></p>
        <div class="builder-step-actions builder-save-actions">
            <button type="button" class="builder-secondary-button" id="cancelEditButton" hidden>Cancel</button>
            <button type="button" class="builder-primary-button" id="savePlanButton" data-guide="builder-save">Save Build Plan</button>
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
    'bicycles' => $bicycles,
    'initial' => $initial
), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
</script>

<script src="<?= h(url('assets/js/builder.js')) ?>?v=<?= h($builderScriptVersion) ?>"></script>
<script src="<?= h(url('assets/js/bicycle-model.js')) ?>?v=<?= h($modelScriptVersion) ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
