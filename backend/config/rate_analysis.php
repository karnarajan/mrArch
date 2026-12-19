<?php

/*
 * Standard rate analysis used to estimate the materials and labour behind each BOQ item.
 * Coefficients are typical Indian site norms (in the spirit of CPWD/IS 7272 data), per unit of the
 * template. They are a starting point: companies edit the prices, and pick another analysis per item.
 *
 * resources: key => [name, unit, type, default price in INR, default price in USD]
 * templates: key => [name, unit, resources [key => qty per unit]]. App\Services\Estimator picks one per item.
 *   'cement_by_grade' => true lets a grade in the description (M15…M35) set the cement bags per cum.
 */

return [
    'resources' => [
        // Materials
        'cement' => ['Cement (50 kg bag)', 'bag', 'material', 400, 9],
        'sand' => ['M-sand / river sand', 'cum', 'material', 2800, 45],
        'agg20' => ['Coarse aggregate 20 mm', 'cum', 'material', 2100, 40],
        'agg40' => ['Coarse aggregate 40 mm', 'cum', 'material', 1900, 38],
        'steel' => ['TMT steel bars', 'kg', 'material', 62, 1.1],
        'binding_wire' => ['Binding wire', 'kg', 'material', 85, 2],
        'shuttering' => ['Shuttering material (ply, props, use)', 'sqm', 'material', 140, 6],
        'bricks' => ['Bricks (chamber / wire-cut)', 'nos', 'material', 9, 0.6],
        'aac' => ['AAC blocks', 'cum', 'material', 4200, 90],
        'block_adhesive' => ['Block jointing mortar', 'kg', 'material', 14, 0.4],
        'tiles' => ['Floor / wall tiles', 'sqm', 'material', 650, 25],
        'tile_adhesive' => ['Tile adhesive', 'kg', 'material', 22, 0.6],
        'putty' => ['Wall putty', 'kg', 'material', 30, 1.5],
        'primer' => ['Primer', 'litre', 'material', 200, 8],
        'paint' => ['Emulsion paint', 'litre', 'material', 300, 12],
        'wp_compound' => ['Waterproofing compound', 'kg', 'material', 180, 6],
        'earth' => ['Earth / gravel for filling (bought)', 'cum', 'material', 700, 20],
        // Labour (per day)
        'mason' => ['Mason', 'day', 'labour', 1000, 220],
        'helper' => ['Helper / mazdoor', 'day', 'labour', 700, 160],
        'carpenter' => ['Carpenter (shuttering)', 'day', 'labour', 1000, 220],
        'bar_bender' => ['Bar bender', 'day', 'labour', 950, 220],
        'tile_layer' => ['Tile layer', 'day', 'labour', 1050, 230],
        'painter' => ['Painter', 'day', 'labour', 900, 200],
        // Equipment
        'excavator' => ['Excavator (JCB) hire', 'hour', 'equipment', 1500, 120],
        'mixer' => ['Concrete mixer and vibrator', 'day', 'equipment', 1200, 90],
    ],

    'cement_bags_per_cum' => ['M10' => 4.4, 'M15' => 6.3, 'M20' => 8.0, 'M25' => 8.5, 'M30' => 9.0, 'M35' => 9.6, 'M40' => 10.2],

    'templates' => [
        'excavation_manual' => ['Excavation by hand', 'cum',
            ['helper' => 0.45]],
        'excavation_machine' => ['Excavation by machine', 'cum',
            ['excavator' => 0.04, 'helper' => 0.08]],
        'backfill' => ['Filling / backfilling with excavated earth', 'cum',
            ['helper' => 0.25]],
        'pcc_148' => ['PCC 1:4:8 (M7.5)', 'cum',
            ['cement' => 3.4, 'sand' => 0.47, 'agg40' => 0.94, 'mason' => 0.1, 'helper' => 1.2, 'mixer' => 0.1]],
        'pcc_124' => ['PCC 1:2:4 (M15)', 'cum',
            ['cement' => 6.3, 'sand' => 0.44, 'agg20' => 0.88, 'mason' => 0.15, 'helper' => 1.8, 'mixer' => 0.1], 'cement_by_grade' => true],
        'rcc_footing' => ['RCC footings / raft incl. shuttering', 'cum',
            ['cement' => 8.5, 'sand' => 0.45, 'agg20' => 0.85, 'shuttering' => 2.5, 'carpenter' => 0.3, 'mason' => 0.25, 'helper' => 2.2, 'mixer' => 0.1], 'cement_by_grade' => true],
        'rcc_column' => ['RCC columns / walls incl. shuttering', 'cum',
            ['cement' => 8.5, 'sand' => 0.45, 'agg20' => 0.85, 'shuttering' => 10, 'carpenter' => 1.2, 'mason' => 0.35, 'helper' => 2.6, 'mixer' => 0.1], 'cement_by_grade' => true],
        'rcc_slab' => ['RCC slabs and beams incl. shuttering', 'cum',
            ['cement' => 8.5, 'sand' => 0.45, 'agg20' => 0.85, 'shuttering' => 7.5, 'carpenter' => 0.9, 'mason' => 0.3, 'helper' => 2.4, 'mixer' => 0.1], 'cement_by_grade' => true],
        'rcc_plain' => ['RCC concrete only (no shuttering)', 'cum',
            ['cement' => 8.5, 'sand' => 0.45, 'agg20' => 0.85, 'mason' => 0.25, 'helper' => 2.0, 'mixer' => 0.1], 'cement_by_grade' => true],
        'steel' => ['Reinforcement steel, cut, bent and tied', 'MT',
            ['steel' => 1050, 'binding_wire' => 8, 'bar_bender' => 6, 'helper' => 6]],
        'brick_230' => ['Brickwork 230 mm in CM 1:6', 'cum',
            ['bricks' => 500, 'cement' => 1.4, 'sand' => 0.29, 'mason' => 0.8, 'helper' => 1.1]],
        'brick_115' => ['Brickwork 115 mm partition in CM 1:4', 'sqm',
            ['bricks' => 55, 'cement' => 0.25, 'sand' => 0.025, 'mason' => 0.15, 'helper' => 0.2]],
        'aac_block' => ['AAC block work', 'cum',
            ['aac' => 1.05, 'block_adhesive' => 25, 'mason' => 0.5, 'helper' => 0.6]],
        'plaster_12' => ['Plaster 12 mm in CM 1:5 (inside)', 'sqm',
            ['cement' => 0.1, 'sand' => 0.016, 'mason' => 0.07, 'helper' => 0.08]],
        'plaster_18' => ['Plaster 18–20 mm in CM 1:4 (outside)', 'sqm',
            ['cement' => 0.17, 'sand' => 0.022, 'wp_compound' => 0.1, 'mason' => 0.09, 'helper' => 0.11]],
        'tiling' => ['Tile / vitrified flooring on cement bed', 'sqm',
            ['tiles' => 1.05, 'cement' => 0.3, 'sand' => 0.025, 'tile_adhesive' => 0.5, 'tile_layer' => 0.1, 'helper' => 0.1]],
        'painting' => ['Putty, primer and 2 coats emulsion', 'sqm',
            ['putty' => 0.6, 'primer' => 0.1, 'paint' => 0.2, 'painter' => 0.06, 'helper' => 0.02]],
        'waterproofing' => ['Waterproofing treatment', 'sqm',
            ['wp_compound' => 1.2, 'cement' => 0.05, 'mason' => 0.03, 'helper' => 0.05]],
    ],

    // Unit spellings and how to convert a BOQ unit into a template's unit (multiply the BOQ qty).
    'unit_conversions' => [
        'cum' => ['cum' => 1, 'cft' => 0.0283168],
        'sqm' => ['sqm' => 1, 'sqft' => 0.092903],
        'MT' => ['MT' => 1, 'kg' => 0.001, 'qtl' => 0.1],
        'rmt' => ['rmt' => 1, 'rft' => 0.3048],
    ],
];
