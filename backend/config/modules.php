<?php

// The module catalogue. Core modules are always on. Every other module can be
// switched on or off per company (Modules page), so they can be rolled out one by one.
//
// A module holds record types. Each type lists its fields:
//   text, textarea, number, money, percent, date, select (options), ref (type: another
//   record type in this company), project (a site), user (a team member), file.
// 'title' is the field shown as the record's name; 'list' marks fields shown in tables.
// 'write' are the roles that add and edit; 'approve' (optional) can change 'status'.

$all = ['owner', 'admin', 'project_manager', 'site_engineer', 'accountant', 'storekeeper'];
$office = ['owner', 'admin', 'project_manager', 'accountant'];
$managers = ['owner', 'admin', 'project_manager'];

return [
    'core' => [
        'daily_reports' => ['name' => 'Daily reports', 'description' => 'Daily progress, labour count, weather and photos from site.'],
        'boq' => ['name' => 'BOQ & estimates', 'description' => 'Bill of quantities from Excel, material and labour estimates, rates.'],
    ],

    // Shown on the Modules page as coming later; they cannot be switched on yet.
    'planned' => [
        'owner_portal' => ['name' => 'Owner portal', 'description' => 'Building owners follow progress, photos and payments from their own phone.'],
        'languages' => ['name' => 'Tamil & Hindi', 'description' => 'The site app in the crew\'s language.'],
        'offline' => ['name' => 'Offline site app', 'description' => 'Record work with no signal; it syncs when back online.'],
        'online_payments' => ['name' => 'Online subscription payments', 'description' => 'Pay the plan by Razorpay (India) or Stripe (US).'],
        'sms_otp' => ['name' => 'Mobile OTP sign-in', 'description' => 'Sign in with a one-time code by SMS.'],
        'ai' => ['name' => 'AI assistant', 'description' => 'Read BOQs and drawings, flag delays and cost overruns.'],
        'integrations' => ['name' => 'Accounting integrations', 'description' => 'Send bills and expenses to Tally or QuickBooks.'],
    ],

    'modules' => [
        'labour' => [
            'name' => 'Labour & attendance',
            'icon' => 'groups',
            'description' => 'Workers, daily attendance per site and wage cost.',
            'types' => [
                'worker' => [
                    'name' => 'Worker', 'plural' => 'Workers', 'title' => 'name', 'project' => false, 'write' => $managers,
                    'fields' => [
                        ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'trade', 'label' => 'Trade', 'type' => 'select', 'options' => ['Mason', 'Helper', 'Carpenter', 'Bar bender', 'Electrician', 'Plumber', 'Painter', 'Tiler', 'Welder', 'Operator', 'Other'], 'list' => true],
                        ['key' => 'phone', 'label' => 'Phone', 'type' => 'text'],
                        ['key' => 'daily_wage', 'label' => 'Daily wage', 'type' => 'money', 'required' => true, 'list' => true],
                        ['key' => 'contractor', 'label' => 'Labour contractor', 'type' => 'text', 'list' => true],
                    ],
                ],
                'attendance' => [
                    'name' => 'Attendance', 'plural' => 'Attendance', 'title' => 'worker', 'project' => true, 'date' => 'date',
                    'write' => ['owner', 'admin', 'project_manager', 'site_engineer'],
                    'fields' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'worker', 'label' => 'Worker', 'type' => 'ref', 'ref' => 'labour.worker', 'required' => true, 'list' => true],
                        ['key' => 'status', 'label' => 'Attendance', 'type' => 'select', 'options' => ['Present', 'Half day', 'Absent'], 'required' => true, 'list' => true],
                        ['key' => 'ot_hours', 'label' => 'Overtime hours', 'type' => 'number', 'list' => true],
                        ['key' => 'note', 'label' => 'Note', 'type' => 'text'],
                    ],
                ],
            ],
        ],

        'materials' => [
            'name' => 'Materials & stock',
            'icon' => 'inventory',
            'description' => 'Material list, receipts and issues at each site, stock in hand and low-stock alerts.',
            'types' => [
                'material' => [
                    'name' => 'Material', 'plural' => 'Materials', 'title' => 'name', 'project' => false, 'write' => array_merge($managers, ['storekeeper']),
                    'fields' => [
                        ['key' => 'name', 'label' => 'Material', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'unit', 'label' => 'Unit', 'type' => 'select', 'options' => ['bag', 'kg', 't', 'cum', 'sqm', 'nos', 'litre', 'rmt', 'load'], 'required' => true, 'list' => true],
                        ['key' => 'min_stock', 'label' => 'Reorder level (per site)', 'type' => 'number', 'list' => true],
                        ['key' => 'rate', 'label' => 'Usual rate', 'type' => 'money', 'list' => true],
                    ],
                ],
                'stock_move' => [
                    'name' => 'Stock entry', 'plural' => 'Stock entries', 'title' => 'material', 'project' => true, 'date' => 'date',
                    'write' => ['owner', 'admin', 'project_manager', 'site_engineer', 'storekeeper'],
                    'fields' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'material', 'label' => 'Material', 'type' => 'ref', 'ref' => 'materials.material', 'required' => true, 'list' => true],
                        ['key' => 'direction', 'label' => 'Entry', 'type' => 'select', 'options' => ['Received', 'Issued', 'Returned'], 'required' => true, 'list' => true],
                        ['key' => 'qty', 'label' => 'Quantity', 'type' => 'number', 'required' => true, 'list' => true],
                        ['key' => 'rate', 'label' => 'Rate', 'type' => 'money'],
                        ['key' => 'supplier', 'label' => 'Supplier / used for', 'type' => 'text', 'list' => true],
                        ['key' => 'challan', 'label' => 'Challan / bill photo', 'type' => 'file'],
                    ],
                ],
            ],
        ],

        'purchase' => [
            'name' => 'Purchase & vendors',
            'icon' => 'shopping_cart',
            'description' => 'Vendor list and purchase orders from request to delivery.',
            'types' => [
                'vendor' => [
                    'name' => 'Vendor', 'plural' => 'Vendors', 'title' => 'name', 'project' => false, 'write' => $office,
                    'fields' => [
                        ['key' => 'name', 'label' => 'Vendor', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'category', 'label' => 'Supplies', 'type' => 'select', 'options' => ['Cement', 'Steel', 'Aggregates', 'Bricks & blocks', 'Electrical', 'Plumbing', 'Tiles', 'Paint', 'Hardware', 'Equipment hire', 'Other'], 'list' => true],
                        ['key' => 'phone', 'label' => 'Phone', 'type' => 'text', 'list' => true],
                        ['key' => 'gstin', 'label' => 'GSTIN / Tax ID', 'type' => 'text'],
                        ['key' => 'address', 'label' => 'Address', 'type' => 'textarea'],
                    ],
                ],
                'purchase_order' => [
                    'name' => 'Purchase order', 'plural' => 'Purchase orders', 'title' => 'po_no', 'project' => true, 'date' => 'date',
                    'write' => array_merge($office, ['site_engineer', 'storekeeper']), 'approve' => $managers,
                    'statuses' => ['Requested', 'Approved', 'Ordered', 'Delivered', 'Cancelled'],
                    'fields' => [
                        ['key' => 'po_no', 'label' => 'PO number', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'vendor', 'label' => 'Vendor', 'type' => 'ref', 'ref' => 'purchase.vendor', 'list' => true],
                        ['key' => 'items', 'label' => 'Items and quantities', 'type' => 'textarea', 'required' => true],
                        ['key' => 'amount', 'label' => 'Amount', 'type' => 'money', 'list' => true],
                        ['key' => 'needed_by', 'label' => 'Needed by', 'type' => 'date', 'list' => true],
                    ],
                ],
            ],
        ],

        'expenses' => [
            'name' => 'Expenses & petty cash',
            'icon' => 'receipt',
            'description' => 'Site expenses with bill photos, approval and totals by category.',
            'types' => [
                'expense' => [
                    'name' => 'Expense', 'plural' => 'Expenses', 'title' => 'description', 'project' => true, 'date' => 'date',
                    'write' => array_merge($office, ['site_engineer', 'storekeeper']), 'approve' => ['owner', 'admin', 'project_manager', 'accountant'],
                    'statuses' => ['Pending', 'Approved', 'Rejected', 'Paid'],
                    'fields' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => ['Fuel', 'Transport', 'Food & tea', 'Tools', 'Repairs', 'Local purchase', 'Labour advance', 'Rent', 'Other'], 'required' => true, 'list' => true],
                        ['key' => 'description', 'label' => 'Description', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'amount', 'label' => 'Amount', 'type' => 'money', 'required' => true, 'list' => true],
                        ['key' => 'paid_to', 'label' => 'Paid to', 'type' => 'text'],
                        ['key' => 'mode', 'label' => 'Paid by', 'type' => 'select', 'options' => ['Cash', 'UPI', 'Bank', 'Card']],
                        ['key' => 'bill', 'label' => 'Bill photo', 'type' => 'file'],
                    ],
                ],
            ],
        ],

        'documents' => [
            'name' => 'Documents & drawings',
            'icon' => 'folder',
            'description' => 'Drawings, approvals and contracts for each site, with revisions.',
            'types' => [
                'document' => [
                    'name' => 'Document', 'plural' => 'Documents', 'title' => 'title', 'project' => true, 'write' => $all,
                    'fields' => [
                        ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'category', 'label' => 'Type', 'type' => 'select', 'options' => ['Architectural drawing', 'Structural drawing', 'MEP drawing', 'Approval / permit', 'Contract', 'Quotation', 'Report', 'Other'], 'required' => true, 'list' => true],
                        ['key' => 'revision', 'label' => 'Revision', 'type' => 'text', 'list' => true],
                        ['key' => 'file', 'label' => 'File', 'type' => 'file', 'required' => true, 'list' => true],
                        ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
                    ],
                ],
            ],
        ],

        'planning' => [
            'name' => 'Planning & schedule',
            'icon' => 'timeline',
            'description' => 'Activities with start and finish dates, progress and a timeline view.',
            'types' => [
                'task' => [
                    'name' => 'Activity', 'plural' => 'Activities', 'title' => 'name', 'project' => true, 'write' => $managers,
                    'statuses' => ['Not started', 'In progress', 'Done', 'Delayed'],
                    'fields' => [
                        ['key' => 'name', 'label' => 'Activity', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'start', 'label' => 'Start', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'finish', 'label' => 'Finish', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'progress', 'label' => 'Progress', 'type' => 'percent', 'list' => true],
                        ['key' => 'owner', 'label' => 'Responsible', 'type' => 'user', 'list' => true],
                    ],
                ],
            ],
        ],

        'quality' => [
            'name' => 'Quality & safety',
            'icon' => 'verified',
            'description' => 'Inspections, quality snags and safety incidents, with photos and follow-up.',
            'types' => [
                'inspection' => [
                    'name' => 'Inspection', 'plural' => 'Inspections', 'title' => 'checklist', 'project' => true, 'date' => 'date',
                    'write' => ['owner', 'admin', 'project_manager', 'site_engineer'],
                    'fields' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'checklist', 'label' => 'Checklist', 'type' => 'select', 'options' => ['Pre-concrete (shuttering & steel)', 'Concrete pour', 'Brickwork', 'Plastering', 'Waterproofing', 'Tiling', 'Electrical conduit', 'Plumbing pressure test', 'Site safety walk'], 'required' => true, 'list' => true],
                        ['key' => 'location', 'label' => 'Location', 'type' => 'text', 'list' => true],
                        ['key' => 'result', 'label' => 'Result', 'type' => 'select', 'options' => ['Passed', 'Passed with remarks', 'Failed'], 'required' => true, 'list' => true],
                        ['key' => 'remarks', 'label' => 'Remarks', 'type' => 'textarea'],
                        ['key' => 'photo', 'label' => 'Photo', 'type' => 'file'],
                    ],
                ],
                'issue' => [
                    'name' => 'Issue', 'plural' => 'Snags & incidents', 'title' => 'description', 'project' => true, 'date' => 'date',
                    'write' => ['owner', 'admin', 'project_manager', 'site_engineer'], 'approve' => ['owner', 'admin', 'project_manager', 'site_engineer'],
                    'statuses' => ['Open', 'In progress', 'Closed'],
                    'fields' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'kind', 'label' => 'Type', 'type' => 'select', 'options' => ['Quality snag', 'Safety observation', 'Safety incident', 'Near miss'], 'required' => true, 'list' => true],
                        ['key' => 'severity', 'label' => 'Severity', 'type' => 'select', 'options' => ['Low', 'Medium', 'High'], 'required' => true, 'list' => true],
                        ['key' => 'description', 'label' => 'Description', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'assigned_to', 'label' => 'Assigned to', 'type' => 'user', 'list' => true],
                        ['key' => 'due', 'label' => 'Due', 'type' => 'date'],
                        ['key' => 'photo', 'label' => 'Photo', 'type' => 'file'],
                    ],
                ],
            ],
        ],

        'client_billing' => [
            'name' => 'Client billing & payments',
            'icon' => 'request_quote',
            'description' => 'Running bills to the client, payments received and what is outstanding.',
            'types' => [
                'client_bill' => [
                    'name' => 'Client bill', 'plural' => 'Client bills', 'title' => 'bill_no', 'project' => true, 'date' => 'date', 'write' => $office,
                    'statuses' => ['Draft', 'Sent', 'Certified', 'Paid'],
                    'fields' => [
                        ['key' => 'bill_no', 'label' => 'Bill number', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'stage', 'label' => 'Stage / description', 'type' => 'text', 'list' => true],
                        ['key' => 'amount', 'label' => 'Amount before tax', 'type' => 'money', 'required' => true, 'list' => true],
                        ['key' => 'tax_pct', 'label' => 'GST / tax %', 'type' => 'percent', 'list' => true],
                        ['key' => 'retention_pct', 'label' => 'Retention %', 'type' => 'percent'],
                    ],
                ],
                'payment' => [
                    'name' => 'Payment received', 'plural' => 'Payments received', 'title' => 'reference', 'project' => true, 'date' => 'date', 'write' => $office,
                    'fields' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'amount', 'label' => 'Amount', 'type' => 'money', 'required' => true, 'list' => true],
                        ['key' => 'mode', 'label' => 'Mode', 'type' => 'select', 'options' => ['Bank transfer', 'Cheque', 'UPI', 'Cash'], 'list' => true],
                        ['key' => 'reference', 'label' => 'Reference', 'type' => 'text', 'list' => true],
                        ['key' => 'against', 'label' => 'Against bill', 'type' => 'ref', 'ref' => 'client_billing.client_bill', 'list' => true],
                    ],
                ],
            ],
        ],

        'subcontract' => [
            'name' => 'Subcontractors',
            'icon' => 'handshake',
            'description' => 'Subcontractors, work orders and their bills against each order.',
            'types' => [
                'subcontractor' => [
                    'name' => 'Subcontractor', 'plural' => 'Subcontractors', 'title' => 'name', 'project' => false, 'write' => $office,
                    'fields' => [
                        ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'trade', 'label' => 'Work', 'type' => 'select', 'options' => ['Civil', 'Shuttering', 'Steel fixing', 'Electrical', 'Plumbing', 'Painting', 'Tiling', 'Fabrication', 'Waterproofing', 'Other'], 'list' => true],
                        ['key' => 'phone', 'label' => 'Phone', 'type' => 'text', 'list' => true],
                    ],
                ],
                'work_order' => [
                    'name' => 'Work order', 'plural' => 'Work orders', 'title' => 'wo_no', 'project' => true, 'date' => 'date', 'write' => $office,
                    'statuses' => ['Open', 'Completed', 'Closed'],
                    'fields' => [
                        ['key' => 'wo_no', 'label' => 'Work order no.', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true],
                        ['key' => 'subcontractor', 'label' => 'Subcontractor', 'type' => 'ref', 'ref' => 'subcontract.subcontractor', 'required' => true, 'list' => true],
                        ['key' => 'scope', 'label' => 'Scope of work', 'type' => 'textarea', 'required' => true],
                        ['key' => 'value', 'label' => 'Order value', 'type' => 'money', 'required' => true, 'list' => true],
                    ],
                ],
                'sub_bill' => [
                    'name' => 'Subcontractor bill', 'plural' => 'Subcontractor bills', 'title' => 'bill_no', 'project' => true, 'date' => 'date', 'write' => $office,
                    'approve' => $managers, 'statuses' => ['Submitted', 'Approved', 'Paid'],
                    'fields' => [
                        ['key' => 'bill_no', 'label' => 'Bill no.', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'work_order', 'label' => 'Work order', 'type' => 'ref', 'ref' => 'subcontract.work_order', 'required' => true, 'list' => true],
                        ['key' => 'amount', 'label' => 'Amount', 'type' => 'money', 'required' => true, 'list' => true],
                    ],
                ],
            ],
        ],

        'equipment' => [
            'name' => 'Equipment',
            'icon' => 'construction',
            'description' => 'Owned and hired machines, daily usage hours, fuel and cost.',
            'types' => [
                'machine' => [
                    'name' => 'Machine', 'plural' => 'Machines', 'title' => 'name', 'project' => false, 'write' => $managers,
                    'fields' => [
                        ['key' => 'name', 'label' => 'Machine', 'type' => 'text', 'required' => true, 'list' => true],
                        ['key' => 'kind', 'label' => 'Type', 'type' => 'select', 'options' => ['Excavator / JCB', 'Concrete mixer', 'Vibrator', 'Tower crane', 'Hoist', 'Tipper', 'Water tanker', 'Generator', 'Other'], 'list' => true],
                        ['key' => 'ownership', 'label' => 'Owned or hired', 'type' => 'select', 'options' => ['Owned', 'Hired'], 'list' => true],
                        ['key' => 'rate_hour', 'label' => 'Rate per hour', 'type' => 'money', 'list' => true],
                    ],
                ],
                'usage' => [
                    'name' => 'Usage log', 'plural' => 'Usage log', 'title' => 'machine', 'project' => true, 'date' => 'date',
                    'write' => ['owner', 'admin', 'project_manager', 'site_engineer'],
                    'fields' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'list' => true],
                        ['key' => 'machine', 'label' => 'Machine', 'type' => 'ref', 'ref' => 'equipment.machine', 'required' => true, 'list' => true],
                        ['key' => 'hours', 'label' => 'Hours worked', 'type' => 'number', 'required' => true, 'list' => true],
                        ['key' => 'fuel', 'label' => 'Fuel (litres)', 'type' => 'number', 'list' => true],
                        ['key' => 'work', 'label' => 'Work done', 'type' => 'text', 'list' => true],
                    ],
                ],
            ],
        ],
    ],
];
