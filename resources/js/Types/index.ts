export interface UserPreferences {
    theme?: 'light' | 'dark';
    sidebar_collapsed?: boolean;
    kpi_period?: string;
}

export interface AuthUser {
    id: number;
    name: string;
    username: string;
    email: string | null;
    phone: string | null;
    job_title: string;
    is_active: boolean;
    preferences: UserPreferences;
    last_login_at: string | null;
}

export interface Warehouse {
    id: number;
    code: string;
    name: string;
    address: string | null;
    is_default: boolean;
    is_active?: boolean;
}

export interface StorageLocationSummary {
    id: number;
    code: string;
    name: string;
    zone_type: string | null;
    description: string | null;
}

export interface StorageLocationRecord extends StorageLocationSummary {
    warehouse_id: number;
    is_active: boolean;
    batches_count: number;
}

export interface ClinicSettings {
    clinic_name: string;
    expiry_critical_days: number;
    expiry_warning_days: number;
    expiry_notice_days: number;
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
}

export interface DashboardMetrics {
    active_items: number;
    active_suppliers: number;
    storage_locations: number;
    total_stock_units: number;
    low_stock_items: number;
    clinic_supply_total_items?: number;
    clinic_supply_low_stock_items?: number;
    near_expiry_batches: number;
    expired_batches: number;
    p3k_total: number;
    p3k_needs_attention: number;
    visits_today: number;
    visits_this_month: number;
    visits_in_period: number;
    visits_with_medicine_in_period: number;
    stock_in_in_period: number;
    stock_out_in_period: number;
    p3k_inspections_in_period: number;
}

export interface PatientVisitItemRecord {
    id: number;
    item_id: number;
    item_name: string;
    base_unit_code: string;
    input_unit_id: number | null;
    input_unit_code: string;
    input_qty: number;
    conversion_factor: number;
    qty: number;
    dosage_notes: string | null;
}

export interface PatientVisitRecord {
    id: number;
    visit_number: string;
    visit_date: string | null;
    check_in_time: string | null;
    check_out_time: string | null;
    employee_name: string;
    employee_id_number: string | null;
    department: string | null;
    complaint: string;
    treatment_notes: string | null;
    goods_issue_id: number | null;
    goods_issue_number: string | null;
    handler_name: string;
    items_count: number;
    items: PatientVisitItemRecord[];
}

export interface LowStockSuggestion {
    id: number;
    name: string;
    base_unit_id: number;
    base_unit_code: string;
    total_stock: number;
    min_stock: number;
    suggested_qty: number;
    track_expiry: boolean;
}

export interface DashboardFirstAidKitSummary {
    id: number;
    code: string;
    name: string;
    location: string;
    pic_name: string | null;
    last_checked_at: string | null;
    last_condition: 'good' | 'needs_refill' | 'damaged' | string;
    is_overdue: boolean;
    needs_refill: boolean;
    shortage_count: number;
    items_count: number;
}

export interface DashboardCharts {
    visitTrend: {
        labels: string[];
        total: number[];
        with_medicine: number[];
    };
    stockFlow: {
        labels: string[];
        stock_in: number[];
        stock_out: number[];
    };
    topMedicines: Array<{
        name: string;
        unit: string;
        qty: number;
    }>;
    visitsByDepartment: {
        labels: string[];
        counts: number[];
    };
    stockHealth: {
        safe: number;
        low: number;
        out: number;
    };
}

export interface DashboardRecentVisit {
    id: number;
    visit_number: string;
    visit_date: string | null;
    employee_name: string;
    department: string | null;
    complaint: string;
    medicines_summary: string;
    handler_name: string;
}

export interface SimpleCategorySettingItem {
    id: number;
    code: string;
    name: string;
    item_type: ItemTypeValue;
    item_type_label: string;
    description: string | null;
    is_active: boolean;
    items_count: number;
}

export interface SimpleUnitSettingItem {
    id: number;
    code: string;
    name: string;
    allow_decimal: boolean;
    is_active: boolean;
    items_count: number;
}

export interface FirstAidKitItemRecord {
    id: number;
    item_id: number;
    item_name: string;
    base_unit_id: number | null;
    base_unit_code: string;
    track_expiry: boolean;
    standard_qty: number;
    current_qty: number;
    shortage_qty: number;
    nearest_expiry_date: string | null;
    clinic_available_stock: number;
}

export interface FirstAidInspectionItemRecord {
    id: number;
    item_name: string;
    base_unit_code: string;
    standard_qty: number;
    actual_qty: number;
    shortage_qty: number;
    expired_or_damaged_qty: number;
    notes: string | null;
}

export interface FirstAidInspectionRecord {
    id: number;
    inspected_at: string | null;
    inspector_name: string;
    box_condition: string;
    seal_intact: boolean;
    notes: string | null;
    items: FirstAidInspectionItemRecord[];
}

export interface FirstAidRefillItemRecord {
    id: number;
    item_name: string;
    base_unit_code: string;
    qty: number;
}

export interface FirstAidRefillRecord {
    id: number;
    refilled_at: string | null;
    refiller_name: string;
    issue_number: string | null;
    notes: string | null;
    items: FirstAidRefillItemRecord[];
}

export interface FirstAidKitRecord {
    id: number;
    code: string;
    name: string;
    location: string;
    pic_name: string | null;
    kit_type: string;
    check_interval_days: number;
    last_checked_at: string | null;
    last_checked_by_name: string | null;
    next_check_date: string | null;
    last_condition: 'good' | 'needs_refill' | 'damaged' | string;
    notes: string | null;
    is_active: boolean;
    is_overdue: boolean;
    needs_refill: boolean;
    shortage_count: number;
    has_history: boolean;
    items: FirstAidKitItemRecord[];
    recent_inspections: FirstAidInspectionRecord[];
    recent_refills: FirstAidRefillRecord[];
}

export interface FirstAidAvailableItem {
    id: number;
    sku: string;
    name: string;
    base_unit_id: number;
    base_unit_code: string;
    track_expiry: boolean;
    available_stock: number;
}

export interface SimpleExpiryAlertRow {
    id: number;
    item_id: number;
    item_name: string;
    base_unit_id: number | null;
    base_unit_code: string;
    expiry_date: string | null;
    days_until_expiry: number;
    alert_level: 'expired' | 'critical' | 'warning' | 'notice';
    qty_remaining: number;
}

export interface SimpleMovementRow {
    id: number;
    item_name: string;
    base_unit_code: string;
    movement_type: string;
    movement_type_label: string;
    reference_number: string;
    qty_change: number;
    qty_after: number;
    notes: string | null;
    creator_name: string;
    moved_at: string | null;
}

export interface AuditLogSummary {
    id: number;
    event: string;
    user_name: string;
    reason: string | null;
    ip_address: string | null;
    created_at: string | null;
}

export interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export type ItemTypeValue = 'medicine' | 'bmhp' | 'equipment' | 'clinic_supply';

export interface CategoryRef {
    id: number;
    code: string;
    name: string;
    item_type: ItemTypeValue;
    is_active?: boolean;
}

export interface CategoryRecord extends CategoryRef {
    parent_id: number | null;
    parent: { id: number; code: string; name: string } | null;
    description: string | null;
    is_active: boolean;
    items_count: number;
    children_count: number;
}

export interface UnitRef {
    id: number;
    code: string;
    name: string;
    allow_decimal: boolean;
}

export interface UnitRecord extends UnitRef {
    is_active: boolean;
    items_count: number;
    conversions_count: number;
}

export interface ItemUnitConversionRecord {
    id?: number;
    from_unit_id: number | null;
    from_unit_code?: string;
    from_unit_name?: string;
    conversion_factor: number;
}

export interface ItemRecord {
    id: number;
    sku: string;
    barcode: string | null;
    name: string;
    generic_name: string | null;
    category_id: number;
    category: CategoryRef | null;
    base_unit_id: number;
    base_unit: UnitRef | null;
    item_type: ItemTypeValue;
    track_batch: boolean;
    track_expiry: boolean;
    min_stock: number;
    max_stock: number | null;
    total_stock: number;
    storage_requirement: string | null;
    description: string | null;
    is_active: boolean;
    has_history: boolean;
    unit_conversions: ItemUnitConversionRecord[];
}

export interface SupplierRecord {
    id: number;
    code: string;
    name: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    tax_id: string | null;
    notes: string | null;
    is_active: boolean;
    goods_receipts_count: number;
    batches_count: number;
}

export interface SystemSettingsForm {
    clinic_name: string;
    clinic_timezone: string;
    expiry_critical_days: number;
    expiry_warning_days: number;
    expiry_notice_days: number;
    dead_stock_days: number;
    unit_cost_optional: boolean;
    currency: string;
    prefix_goods_receipt: string;
    prefix_goods_issue: string;
    prefix_stock_opname: string;
    prefix_purchase_request: string;
    p3k_check_interval_days: number;
}

export interface GlobalSearchResultItem {
    id: number;
    code?: string;
    sku?: string;
    name: string;
    subtitle: string;
    url: string;
}

export interface GlobalSearchResults {
    items: GlobalSearchResultItem[];
    suppliers: GlobalSearchResultItem[];
    categories: GlobalSearchResultItem[];
    locations: GlobalSearchResultItem[];
    receipts: GlobalSearchResultItem[];
    issues: GlobalSearchResultItem[];
    first_aid_kits: GlobalSearchResultItem[];
    patient_visits: GlobalSearchResultItem[];
}

export type DocumentStatusValue = 'draft' | 'posted' | 'reversed' | 'cancelled';

export interface TransactionUnitOption {
    id: number;
    code: string;
    name: string;
    allow_decimal: boolean;
    conversion_factor: number;
}

export interface AvailableBatchOption {
    id: number;
    item_id: number;
    batch_number: string;
    expiry_date: string | null;
    qty_remaining: number;
    status: string;
    is_expired: boolean;
}

export interface TransactionItemOption {
    id: number;
    sku: string;
    name: string;
    item_type: ItemTypeValue;
    track_batch: boolean;
    track_expiry: boolean;
    base_unit_id: number;
    base_unit_code: string | null;
    available_stock: number;
    expired_stock?: number;
    batches?: AvailableBatchOption[];
    units: TransactionUnitOption[];
}

export interface GoodsReceiptItemRecord {
    id: number;
    item_id: number;
    item_sku: string | null;
    item_name: string | null;
    base_unit_code: string | null;
    batch_id: number | null;
    batch_number: string | null;
    expiry_date: string | null;
    storage_location_id: number | null;
    storage_location_name: string | null;
    input_unit_id: number;
    input_unit_code: string | null;
    input_qty: number;
    conversion_factor: number;
    base_qty: number;
    unit_cost: number | null;
}

export interface ClinicSupplySummary {
    total_items: number;
    total_stock_units: number;
    low_stock_items: number;
    month_in: number;
    month_out: number;
    total_in_records: number;
    total_out_records: number;
}

export interface ClinicSupplyStockRecord extends StockOverviewRecord {
    month_in: number;
    month_out: number;
}

export interface ClinicSupplyHistoryRow {
    uid: string;
    direction: 'in' | 'out';
    date: string | null;
    document_id: number;
    document_number: string;
    item_id: number;
    item_sku: string | null;
    item_name: string;
    base_unit_code: string | null;
    input_qty: number;
    input_unit_code: string | null;
    conversion_factor: number;
    base_qty: number;
    qty_after: number | null;
    label: string;
    notes: string | null;
    creator_name: string | null;
    is_pure_clinic_supply: boolean;
    document: GoodsReceiptRecord | GoodsIssueRecord;
}

export interface GoodsReceiptRecord {
    id: number;
    receipt_number: string;
    warehouse_id: number;
    supplier_id: number | null;
    supplier: { id: number; code: string; name: string } | null;
    source_name: string;
    receipt_date: string | null;
    supplier_invoice_no: string | null;
    status: DocumentStatusValue;
    reversal_reason: string | null;
    notes: string | null;
    has_attachment: boolean;
    created_by_name: string | null;
    posted_by_name: string | null;
    posted_at: string | null;
    items_count: number;
    total_value: number | null;
    is_pure_clinic_supply?: boolean;
    items: GoodsReceiptItemRecord[];
}

export interface GoodsIssueItemRecord {
    id: number;
    item_id: number;
    item_sku: string | null;
    item_name: string | null;
    base_unit_code: string | null;
    batch_id: number | null;
    batch_number: string | null;
    expiry_date: string | null;
    input_unit_id: number;
    input_unit_code: string | null;
    input_qty: number;
    conversion_factor: number;
    base_qty: number;
    unit_cost: number | null;
}

export interface GoodsIssueRecord {
    id: number;
    issue_number: string;
    warehouse_id: number;
    issue_date: string | null;
    issue_type: string;
    issue_type_label: string;
    first_aid_kit_id: number | null;
    first_aid_kit_name: string | null;
    recipient_unit: string | null;
    reference_code: string | null;
    status: DocumentStatusValue;
    reversal_reason: string | null;
    notes: string | null;
    created_by_name: string | null;
    posted_by_name: string | null;
    posted_at: string | null;
    items_count: number;
    is_pure_clinic_supply?: boolean;
    items: GoodsIssueItemRecord[];
}

export interface InventoryItemOption {
    id: number;
    sku: string;
    name: string;
}

export interface StockBatchSummary {
    id: number;
    batch_number: string;
    storage_location_code: string | null;
    storage_location_name: string | null;
    supplier_name: string | null;
    expiry_date: string | null;
    days_until_expiry: number | null;
    qty_remaining: number;
    unit_cost: number | null;
    status: string;
    status_label: string;
}

export interface StockOverviewRecord {
    id: number;
    sku: string;
    barcode: string | null;
    name: string;
    generic_name: string | null;
    item_type: ItemTypeValue;
    category_id?: number;
    category_name: string | null;
    base_unit_id?: number;
    base_unit_code: string | null;
    unit_conversions?: ItemUnitConversionRecord[];
    description?: string | null;
    is_active?: boolean;
    has_history?: boolean;
    track_batch: boolean;
    track_expiry: boolean;
    min_stock: number;
    max_stock: number | null;
    total_stock: number;
    stock_status: 'out_of_stock' | 'low' | 'overstock' | 'normal';
    avg_unit_cost: number | null;
    stock_value: number | null;
    active_batches_count: number;
    quarantined_batches_count: number;
    expired_batches_count: number;
    nearest_expiry_date: string | null;
    nearest_expiry_days: number | null;
    last_movement_at: string | null;
    batches: StockBatchSummary[];
}

export interface StockMonitoringSummary {
    total_items: number;
    total_stock_units: number;
    low_stock_items: number;
    out_of_stock_items: number;
    total_stock_value: number;
}

export interface BatchMonitorRecord {
    id: number;
    item_id: number;
    item_sku: string | null;
    item_name: string | null;
    item_type: ItemTypeValue | null;
    base_unit_code: string | null;
    batch_number: string;
    storage_location_id: number | null;
    storage_location_code: string | null;
    storage_location_name: string | null;
    supplier_name: string | null;
    received_date: string | null;
    expiry_date: string | null;
    days_until_expiry: number | null;
    is_expired: boolean;
    qty_received: number;
    qty_remaining: number;
    unit_cost: number | null;
    status: string;
    effective_status: string;
    effective_status_label: string;
}

export interface BatchMonitoringSummary {
    active_batches: number;
    quarantined_batches: number;
    expired_batches: number;
    depleted_batches: number;
}

export interface ExpiryMonitorRecord {
    id: number;
    item_id: number;
    item_sku: string | null;
    item_name: string | null;
    base_unit_code: string | null;
    batch_number: string;
    storage_location_code: string | null;
    storage_location_name: string | null;
    expiry_date: string | null;
    days_until_expiry: number;
    alert_level: 'expired' | 'critical' | 'warning' | 'notice' | 'safe';
    qty_remaining: number;
    unit_cost: number | null;
    value_at_risk: number | null;
    status: string;
    status_label: string;
}

export interface ExpiryMonitoringSummary {
    expired: number;
    critical: number;
    warning: number;
    notice: number;
    total_value_at_risk: number;
}

export interface ExpiryThresholds {
    critical_days: number;
    warning_days: number;
    notice_days: number;
}

export interface StockMovementRecord {
    id: number;
    item_id: number;
    item_sku: string | null;
    item_name: string | null;
    base_unit_code: string | null;
    batch_id: number | null;
    batch_number: string | null;
    movement_type: string;
    movement_type_label: string;
    reference_type: string;
    reference_id: number;
    reference_number: string;
    qty_before: number;
    qty_change: number;
    qty_after: number;
    unit_cost: number | null;
    notes: string | null;
    creator_name: string;
    moved_at: string | null;
}

export interface StockMovementSummary {
    total_movements: number;
    total_in: number;
    total_out: number;
    net_change: number;
}

export interface SimpleDepartmentSettingItem {
    id: number;
    name: string;
    is_active: boolean;
    visits_count: number;
}

export interface StorageTableMetric {
    key: string;
    table: string;
    label: string;
    category: 'history' | 'system' | 'master';
    row_count: number;
    size_bytes: number | null;
    cleanable: boolean;
}

export interface StorageOverview {
    driver: string;
    driver_label: string;
    total_bytes: number;
    quota_bytes: number;
    usage_percent: number;
    status: 'safe' | 'warning' | 'danger';
    last_cleaned_at: string | null;
    quick_clean: {
        expired_sessions: number;
        expired_cache: number;
        old_export_jobs: number;
        total: number;
    };
    tables: StorageTableMetric[];
}

export interface PurgePreviewResult {
    cutoff_date: string;
    include_transactions: boolean;
    include_logs: boolean;
    counts: {
        patient_visits: number;
        goods_receipts: number;
        goods_issues: number;
        first_aid_kit_inspections: number;
        first_aid_kit_refills: number;
        stock_movements: number;
        depleted_batches: number;
        audit_logs: number;
        export_jobs: number;
    };
    total_rows: number;
}

export interface SessionConfig {
    idle_timeout_minutes: number;
    warning_seconds: number;
}

export interface SharedPageProps {
    [key: string]: unknown;
    auth: {
        user: AuthUser | null;
        roles: string[];
        permissions: string[];
    };
    activeWarehouse: Warehouse | null;
    clinicSettings: ClinicSettings;
    session?: SessionConfig;
    flash: FlashMessages;
}
