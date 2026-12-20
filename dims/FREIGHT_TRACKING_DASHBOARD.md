# Freight Tracking Dashboard - Specification Document

**Version:** 1.0
**Date:** June 2026
**Status:** Design Phase

---

## 1. Overview

A standalone freight tracking service that integrates with DIMS shipping freight data. Provides real-time manual tracking updates with an airport-style departure/arrival board interface. Tracks shipment status from origin to final delivery with 12 distinct status states and color-coded visualization.

### Key Features
- Manual tracking updates (no GPS)
- On-demand FindTEU tracking for ISO container numbers
- Airport-style live dashboard
- DIMS freight data integration
- Status-based color coding
- Timeline tracking history
- City/location tracking
- Status and ETD synchronisation with DIMS freight data while preserving historical snapshots
- Timezone support

### FindTEU tracking

Administrators and managers can select **Sync FindTEU** on the main dashboard,
tracking dashboard or freight detail page. A sync fetches the public FindTEU
result for the freight's four-letter, seven-digit container number. It then:

1. Archives the current tracking timeline as read-only history.
2. Replaces the current timeline with completed FindTEU events.
3. Stores future milestones separately as expected events.
4. Updates the freight's current status, origin and ETA.

The manual tracking form remains available and unchanged. **More Details**
opens the last successful FindTEU result without making another provider
request. Failed provider requests leave the current tracking data untouched.

Run `20261104_findteu_tracking.sql` before deploying the PHP changes. The
optional `FINDTEU_PUBLIC_TRACK_URL` environment variable can override the
public tracking endpoint. Since this integration reads a public HTML response
rather than a documented API contract, parser maintenance may be required if
FindTEU changes its response markup.

---

## 2. Architecture

### 2.1 System Design

```
┌─────────────────────────────────────────────┐
│   Freight Tracking Service (Standalone)     │
├─────────────────────────────────────────────┤
│                                             │
│  ┌──────────────────┐  ┌─────────────────┐ │
│  │ Dashboard        │  │ Update Form     │ │
│  │ (Live Board)     │  │ (Manual Entry)  │ │
│  └────────┬─────────┘  └────────┬────────┘ │
│           │                     │          │
│           └─────────┬───────────┘          │
│                     │                      │
│           ┌─────────▼──────────┐           │
│           │ Tracking Service   │           │
│           │ (Backend Logic)    │           │
│           └─────────┬──────────┘           │
│                     │                      │
│         ┌───────────┴───────────┐          │
│         │                       │          │
│    ┌────▼─────┐           ┌────▼─────┐   │
│    │ Own DB   │           │ DIMS DB   │   │
│    │ Tables   │           │ (Read)    │   │
│    └──────────┘           └───────────┘   │
│                                             │
└─────────────────────────────────────────────┘
```

### 2.2 Database Tables (New)

#### 2.2.1 `freight_tracking_updates` Table

```sql
CREATE TABLE freight_tracking_updates (
    id INT AUTO_INCREMENT PRIMARY KEY,

    -- Reference to DIMS shipping_freight
    freight_id INT NOT NULL,
    container_number VARCHAR(50) NOT NULL,

    -- Origin (Port of Departure)
    origin_port VARCHAR(100) NOT NULL,
    origin_country VARCHAR(100) NOT NULL,
    origin_date DATE NOT NULL,
    origin_time TIME NOT NULL,

    -- Destination (Port of Arrival)
    destination_port VARCHAR(100) NOT NULL,
    destination_country VARCHAR(100) NOT NULL,

    -- Status & Tracking
    status ENUM('AT_ORIGIN', 'PENDING', 'IN_TRANSIT', 'ARRIVED', 'DELAYED', 'SEIZED',
                'CANCELLED', 'CUSTOMS_CLEARANCE', 'OUT_FOR_DELIVERY',
                'DELIVERED', 'WAREHOUSE', 'PORT', 'INSPECTION') NOT NULL,

    -- Current Update Details
    update_date DATE NOT NULL,
    update_time TIME NOT NULL,
    on_time ENUM('Y', 'N') DEFAULT 'Y',

    -- Current Location (can be "At Sea" with state "N/A")
    city VARCHAR(100) NOT NULL,
    state VARCHAR(50) NOT NULL,
    timezone ENUM('PST', 'CST', 'EST', 'MST') DEFAULT 'EST',

    -- ETA (Destination)
    eta_date DATE,
    eta_time TIME,

    -- Notes
    status_notes LONGTEXT,
    carrier_status_notes TEXT,

    -- Metadata
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Indexes
    INDEX idx_freight_id (freight_id),
    INDEX idx_container_number (container_number),
    INDEX idx_status (status),
    INDEX idx_update_date (update_date),
    INDEX idx_origin_country (origin_country),
    INDEX idx_created_at (created_at),

    FOREIGN KEY (freight_id) REFERENCES shipping_freight(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### 2.2.2 `freight_tracking_latest` View

```sql
CREATE VIEW freight_tracking_latest AS
SELECT
    sf.id as freight_id,
    sf.container_number,
    sf.vendor,
    sf.ship_date,
    ftu.origin_port,
    ftu.origin_country,
    ftu.destination_port,
    ftu.destination_country,
    ftu.status,
    ftu.update_date,
    ftu.update_time,
    ftu.city,
    ftu.state,
    ftu.timezone,
    ftu.eta_date,
    ftu.eta_time,
    ftu.on_time,
    ftu.status_notes,
    ftu.created_at
FROM shipping_freight sf
LEFT JOIN (
    SELECT
        freight_id,
        origin_port,
        origin_country,
        destination_port,
        destination_country,
        status,
        update_date,
        update_time,
        city,
        state,
        timezone,
        eta_date,
        eta_time,
        on_time,
        status_notes,
        created_at,
        ROW_NUMBER() OVER (PARTITION BY freight_id ORDER BY created_at DESC) as rn
    FROM freight_tracking_updates
) ftu ON sf.id = ftu.freight_id AND ftu.rn = 1
ORDER BY ftu.created_at DESC;
```

---

## 3. Status System & Color Coding

### 3.1 Status Definitions & Colors

| Status | Color | Hex | Description |
|--------|-------|-----|-------------|
| **AT_ORIGIN** | Light Gray | #95a5a6 | At origin port, awaiting departure |
| **PENDING** | Gray | #6c757d | Awaiting shipment to begin |
| **IN_TRANSIT** | Blue | #007bff | Actively moving in transit |
| **ARRIVED** | Green | #28a745 | Reached destination city/port |
| **DELAYED** | Orange | #fd7e14 | Behind original schedule |
| **SEIZED** | Red | #dc3545 | Customs/legal hold, cannot proceed |
| **CANCELLED** | Dark Gray | #343a40 | Shipment cancelled/aborted |
| **CUSTOMS_CLEARANCE** | Yellow | #ffc107 | Undergoing customs inspection |
| **OUT_FOR_DELIVERY** | Light Blue | #17a2b8 | Final mile delivery stage |
| **DELIVERED** | Dark Green | #155724 | Successfully delivered |
| **WAREHOUSE** | Purple | #6f42c1 | In warehouse/storage |
| **PORT** | Teal | #20c997 | At port/terminal facility |
| **INSPECTION** | Amber | #ff9800 | Quality/safety inspection |

### 3.2 Status Hierarchy & Transitions

```
AT_ORIGIN (origin port, awaiting departure)
  ↓
PENDING (ready to ship)
  ↓
IN_TRANSIT (primary path)
  ├─→ PORT (route via port)
  │    ├─→ CUSTOMS_CLEARANCE
  │    │    ├─→ IN_TRANSIT
  │    │    └─→ SEIZED
  │    └─→ IN_TRANSIT
  │
  ├─→ CUSTOMS_CLEARANCE
  │    ├─→ IN_TRANSIT
  │    └─→ SEIZED
  │
  ├─→ WAREHOUSE (hold/consolidation)
  │    └─→ IN_TRANSIT
  │
  ├─→ INSPECTION
  │    ├─→ IN_TRANSIT
  │    └─→ SEIZED
  │
  └─→ DELAYED (any point)
       └─→ (resumes original path)

ARRIVED (at destination country/port)
  ↓
OUT_FOR_DELIVERY (final mile delivery stage)
  ↓
DELIVERED (terminal state)

CANCELLED (terminal state)

SEIZED (terminal state - requires intervention)
```

---

## 4. Manual Update Form

### 4.1 Form Specification

Form URL: `/freight_tracking/update.php`
Method: POST
Permission: Admin, Manager roles

### 4.2 Form Fields

#### Select Freight
```html
<label>Freight Number *</label>
<select name="freight_id" required>
    <!-- Populated from DIMS shipping_freight -->
    <!-- Shows: [Container#] - Origin to Destination - Vendor -->
</select>
```

#### Origin Information (Port of Departure) - First Update Only
```html
<label>Origin Port *</label>
<input type="text" name="origin_port" placeholder="e.g., Shanghai Port, Hong Kong Port" required>

<label>Origin Country *</label>
<select name="origin_country" required>
    <option value="">-- Select Country --</option>
    <option value="China">China</option>
    <option value="Japan">Japan</option>
    <option value="South Korea">South Korea</option>
    <option value="Vietnam">Vietnam</option>
    <option value="Thailand">Thailand</option>
    <option value="Singapore">Singapore</option>
    <option value="India">India</option>
    <!-- ... all countries ... -->
</select>

<label>Origin Departure Date *</label>
<input type="date" name="origin_date" required>

<label>Origin Departure Time (24hr) *</label>
<input type="time" name="origin_time" placeholder="HH:MM" required>
```

#### Destination Information (Port of Arrival) - First Update Only
```html
<label>Destination Port *</label>
<input type="text" name="destination_port" placeholder="e.g., Los Angeles Port, Seattle Port" required>

<label>Destination Country *</label>
<select name="destination_country" required>
    <option value="">-- Select Country --</option>
    <option value="United States">United States</option>
    <option value="Canada">Canada</option>
    <option value="Mexico">Mexico</option>
    <!-- ... all countries ... -->
</select>
```

**Note:** Origin and destination fields appear only on first update for a freight. Subsequent updates pre-fill these as read-only values.

#### Update Status
```html
<label>Update Status *</label>
<select name="status" required>
    <option value="">-- Select Status --</option>
    <option value="AT_ORIGIN">At Origin Port</option>
    <option value="PENDING">Pending</option>
    <option value="IN_TRANSIT">In Transit</option>
    <option value="ARRIVED">Arrived</option>
    <option value="DELAYED">Delayed</option>
    <option value="SEIZED">Seized</option>
    <option value="CANCELLED">Cancelled</option>
    <option value="CUSTOMS_CLEARANCE">Customs Clearance</option>
    <option value="OUT_FOR_DELIVERY">Out for Delivery</option>
    <option value="DELIVERED">Delivered</option>
    <option value="WAREHOUSE">Warehouse</option>
    <option value="PORT">Port</option>
    <option value="INSPECTION">Inspection</option>
</select>
```

#### Date & Time (Military Format)
```html
<label>Update Date *</label>
<input type="date" name="update_date" required>
<!-- Shows: MM/DD/YY -->

<label>Update Time (24hr) *</label>
<input type="time" name="update_time" placeholder="HH:MM" required>
<!-- Validates military format: 00:00 - 23:59 -->
```

#### On Time Status
```html
<label>On Time *</label>
<div class="radio-group">
    <input type="radio" name="on_time" value="Y" checked> Yes
    <input type="radio" name="on_time" value="N"> No
</div>
```

#### Carrier ETA
```html
<label>Carrier ETA Date</label>
<input type="date" name="eta_date">
<!-- Optional -->

<label>ETA Time (24hr)</label>
<input type="time" name="eta_time" placeholder="HH:MM">
<!-- Optional, 24-hour format -->
```

#### Current Location
```html
<div class="form-group">
    <label>
        <input type="checkbox" id="at_sea_checkbox" name="at_sea" value="1">
        Currently at sea
    </label>
</div>

<div id="location_fields">
    <label>City *</label>
    <input type="text" name="city" id="city" placeholder="e.g., Gallup" required>

    <label>State *</label>
    <select name="state" id="state" required>
        <option value="">-- Select State --</option>
        <option value="AL">Alabama (AL)</option>
        <!-- ... all US states ... -->
        <option value="N/A">N/A (At Sea)</option>
    </select>
</div>

<!-- JavaScript: When "at sea" checked, auto-fill city="At Sea", state="N/A", disable fields -->
```

#### Time Zone
```html
<label>Time Zone *</label>
<div class="radio-group">
    <input type="radio" name="timezone" value="PST" checked> PST (Pacific)
    <input type="radio" name="timezone" value="CST"> CST (Central)
    <input type="radio" name="timezone" value="EST"> EST (Eastern)
    <input type="radio" name="timezone" value="MST"> MST (Mountain)
</div>
```

#### Status Notes
```html
<label>Carrier Status Notes</label>
<textarea name="carrier_status_notes" rows="5" placeholder="Detailed tracking notes..."></textarea>
```

#### Additional Notes
```html
<label>Internal Notes</label>
<textarea name="status_notes" rows="5" placeholder="Internal tracking information..."></textarea>
```

### 4.3 Form Validation

- Freight number: Required, must exist in DIMS
- Status: Required, must be valid enum
- Update date: Required, cannot be in future
- Update time: Required, valid 24-hour format (00:00-23:59)
- On time: Required, Y or N
- City: Required, min 2 characters
- State: Required, valid US state code
- Timezone: Required, one of PST/CST/EST/MST
- ETA date: Optional but if provided, must be >= update_date
- ETA time: Optional but if provided, requires ETA date

---

## 5. Airport-Style Dashboard

### 5.1 Dashboard URL & Access

URL: `/freight_tracking/dashboard.php`
Permission: Authenticated users (read-only for staff, edit for managers/admins)

### 5.2 Dashboard Layout

```
╔════════════════════════════════════════════════════════════════════════════╗
║                   FREIGHT TRACKING LIVE BOARD                             ║
╠════════════════════════════════════════════════════════════════════════════╣
║                                                                            ║
║  🔄 Auto-refresh: 30s  |  Search: [Freight#____]  |  Filter: [Status]    ║
║                                                                            ║
╠════════════════════════════════════════════════════════════════════════════╣
║                                                                            ║
║  ┌──────────┬─────────────┬─────────────┬──────────────┬──────────┬──────────┐ ║
║  │ Freight# │ Origin      │ Destination │ Current      │ Status   │ ETA      │ ║
║  │          │             │             │ Location     │          │          │ ║
║  ├──────────┼─────────────┼─────────────┼──────────────┼──────────┼──────────┤ ║
║  │CCLU7745  │ Shanghai,   │ LA Port,    │ At Sea       │[IN TRAN] │ 06/08    │ ║
║  │          │ CN          │ US          │ (Pacific)    │ Blue     │ 14:00    │ ║
║  ├──────────┼─────────────┼─────────────┼──────────────┼──────────┼──────────┤ ║
║  │SEATAC78  │ Busan,      │ Seattle,    │ Port LA,     │[CUSTOMS] │ 06/06    │ ║
║  │          │ KR          │ US          │ CA           │ Yellow   │ 09:00    │ ║
║  ├──────────┼─────────────┼─────────────┼──────────────┼──────────┼──────────┤ ║
║  │ONEU5010  │ Yokohama,   │ Oakland,    │ San          │[DELIVER] │ -        │ ║
║  │          │ JP          │ US          │ Francisco, CA│ Dark Grn │          │ ║
║  ├──────────┼─────────────┼─────────────┼──────────────┼──────────┼──────────┤ ║
║  │ ...      │ ...         │ ...         │ ...          │ ...      │ ...      │ ║
║  └──────────┴─────────────┴─────────────┴──────────────┴──────────┴──────────┘ ║
║                                                                            ║
║  Last Updated: 06/04/26 10:42 AM                                          ║
║                                                                            ║
╚════════════════════════════════════════════════════════════════════════════╝
```

### 5.3 Board Specifications

**Columns:**
1. **Freight#** - Container number (clickable for details)
2. **Origin** - Origin port and country
3. **Destination** - Destination port and country
4. **Current Location** - "At Sea" or "Gallup, AL"
5. **Status** - Current status with color badge
6. **ETA** - Estimated arrival date/time

**Features:**
- Real-time updates (auto-refresh every 30 seconds)
- Color-coded status badges
- Click freight number → detailed timeline view
- Search by freight/container number
- Filter by status
- Sort by date, status, location
- Pagination (10 per page)
- Mobile responsive

### 5.4 Freight Detail Timeline View

When clicking on freight number, show:

```
┌──────────────────────────────────────────────────────────────┐
│ CCLU7745620                                                  │
│ Shanghai Port, China → Los Angeles Port, USA                 │
├──────────────────────────────────────────────────────────────┤
│ Departed: 06/01/26 09:00 | Est Arrival: 06/08/26 14:00     │
│ Vendor: XLNC Services | Days in Transit: 3                  │
└──────────────────────────────────────────────────────────────┘

ROUTE:
Origin: Shanghai Port, China (Departed: 06/01/26 09:00)
Destination: Los Angeles Port, USA (ETA: 06/08/26 14:00)
Current Location: At Sea (Pacific Ocean)

Timeline:
──────────────────────────────────────────────────

06/01/26 09:00 - AT_ORIGIN
  Current Location: Shanghai Port, China
  Notes: Cargo loaded on container vessel

06/01/26 18:00 - PENDING
  Current Location: Shanghai Port, China
  Notes: Awaiting departure clearance

06/02/26 14:30 - IN_TRANSIT
  Current Location: At Sea (Pacific Ocean)
  Notes: Departed Shanghai Port, en route to USA

06/04/26 10:42 - IN_TRANSIT ⬤ LATEST
  Current Location: At Sea (Pacific Ocean)
  ETA: 06/08/26 14:00
  Days Remaining: 4 days
  Notes: On schedule, no delays

Forecast:
──────────────────────────────────────────────────
06/06/26 - ARRIVED at Los Angeles Port (Expected)
06/06/26 - CUSTOMS_CLEARANCE (Expected)
06/08/26 - OUT_FOR_DELIVERY (Expected)
06/10/26 - DELIVERED (Expected)
```

---

## 6. Backend Implementation

### 6.1 API Endpoints

#### Get All Freights (Dashboard)
```
GET /freight_tracking/api/shipments.php
Response: JSON array of latest tracking for each freight
```

#### Get Freight Details
```
GET /freight_tracking/api/freight/{freight_id}/timeline.php
Response: JSON array of all tracking updates for freight
```

#### Add Tracking Update
```
POST /freight_tracking/api/update.php
Body: {
  freight_id, status, update_date, update_time,
  on_time, city, state, timezone,
  eta_date, eta_time, carrier_status_notes, status_notes
}
Response: {success, message, update_id}
```

#### Get DIMS Freight List
```
GET /freight_tracking/api/dims-freight.php?status=pending
Response: JSON array of DIMS shipping_freight records
```

### 6.2 Key Functions

#### Insert Tracking Update
```php
function addTrackingUpdate($freight_id, $container_number, $status,
                          $update_date, $update_time, $on_time,
                          $city, $state, $timezone, $eta_date, $eta_time,
                          $carrier_notes, $status_notes, $user_id) {
    // Validate freight exists in DIMS
    // Insert into freight_tracking_updates
    // Synchronise shipping_freight status and ETD in the same transaction
    // Log activity
    // Return update_id
}
```

#### Get Latest Status for Freight
```php
function getLatestStatus($freight_id) {
    // Query freight_tracking_latest view
    // Return latest tracking record
}
```

#### Get Timeline for Freight
```php
function getFreightTimeline($freight_id) {
    // Query all updates for freight
    // Return ordered by date DESC
    // Format with status colors
}
```

---

## 7. Frontend Components

### 7.1 Files to Create

```
/freight_tracking/
├── index.php                  # Main dashboard
├── dashboard.php              # Live board (same as index)
├── update.php                 # Manual update form
├── detail.php                 # Freight detail/timeline view
├── api/
│   ├── shipments.php         # Get all shipments
│   ├── freight.php           # Get freight details
│   ├── update.php            # Add update
│   └── dims-freight.php      # Get DIMS freight list
├── assets/
│   ├── css/tracking.css      # Styling
│   └── js/tracking.js        # JavaScript functionality
└── includes/
    ├── functions.php         # Helper functions
    └── status-colors.php     # Status to color mapping
```

### 7.2 CSS Classes

```css
.status-badge {
    padding: 4px 8px;
    border-radius: 4px;
    font-weight: 600;
    text-transform: uppercase;
    font-size: 11px;
}

.status-pending { background: #6c757d; color: white; }
.status-in_transit { background: #007bff; color: white; }
.status-arrived { background: #28a745; color: white; }
.status-delayed { background: #fd7e14; color: white; }
.status-seized { background: #dc3545; color: white; }
.status-cancelled { background: #343a40; color: white; }
.status-customs_clearance { background: #ffc107; color: black; }
.status-out_for_delivery { background: #17a2b8; color: white; }
.status-delivered { background: #155724; color: white; }
.status-warehouse { background: #6f42c1; color: white; }
.status-port { background: #20c997; color: white; }
.status-inspection { background: #ff9800; color: white; }

.freight-board {
    display: table;
    width: 100%;
    border-collapse: collapse;
    font-family: 'Courier New', monospace;
}

.freight-row {
    display: table-row;
    border-bottom: 1px solid #ddd;
}

.freight-cell {
    display: table-cell;
    padding: 12px 15px;
    vertical-align: middle;
}
```

---

## 8. Integration with DIMS

### 8.1 Data Flow

1. **Read from DIMS:**
   - `shipping_freight` - freight_id, container_number, vendor, ship_date, status
   - Link by freight_id or container_number

2. **Write to Tracking DB:**
   - `freight_tracking_updates` - all tracking information
   - Separate from DIMS, own tables

3. **Display on Dashboard:**
   - Query `freight_tracking_latest` view
   - Show combined DIMS + tracking data
   - Color-code by tracking status

### 8.2 Database Connection

Service uses same config.php as DIMS for connection:
```php
require_once '../config.php'; // DIMS config
// Connection $conn available for both databases (same server)
```

---

## 9. User Roles & Permissions

| Role | View Dashboard | Update Status | Edit Update | Delete Update |
|------|---|---|---|---|
| Staff | ✓ | ✗ | ✗ | ✗ |
| Manager | ✓ | ✓ | ✓ | ✓ |
| Admin | ✓ | ✓ | ✓ | ✓ |

---

## 10. Implementation Checklist

### Phase 1: Database & Core
- [ ] Create `freight_tracking_updates` table
- [ ] Create `freight_tracking_latest` view
- [ ] Create database migration script

### Phase 2: Backend API
- [ ] `/api/shipments.php` - Get all freights
- [ ] `/api/freight.php?id=X` - Get freight details
- [ ] `/api/update.php` - Add tracking update
- [ ] `/api/dims-freight.php` - Get DIMS freight list

### Phase 3: Frontend - Dashboard
- [ ] `/dashboard.php` - Live board display
- [ ] `/detail.php` - Freight timeline view
- [ ] `/assets/css/tracking.css` - Styling
- [ ] `/assets/js/tracking.js` - Auto-refresh, interactions

### Phase 4: Frontend - Update Form
- [ ] `/update.php` - Manual update form
- [ ] Form validation
- [ ] Success/error messages

### Phase 5: Polish
- [ ] Mobile responsive design
- [ ] Performance optimization
- [ ] Error handling
- [ ] User documentation

---

## 11. Data Examples

### Sample Tracking Record

```json
{
  "id": 1,
  "freight_id": 5,
  "container_number": "CCLU7745620",
  "status": "IN_TRANSIT",
  "update_date": "2026-06-04",
  "update_time": "10:42:00",
  "on_time": "Y",
  "city": "Gallup",
  "state": "AL",
  "timezone": "EST",
  "eta_date": "2026-06-08",
  "eta_time": "14:00:00",
  "status_notes": "Cargo in good condition",
  "carrier_status_notes": "On schedule, no delays",
  "created_by": 3,
  "created_at": "2026-06-04 10:42:00"
}
```

---

## 12. Future Enhancements

1. **Notifications**
   - Email alerts for status changes
   - SMS alerts for SEIZED/DELAYED
   - Webhook notifications

2. **Advanced Features**
   - Predictive analytics (ETA accuracy)
   - Historical analysis & reports
   - Integration with carrier APIs
   - Exception management workflows
   - Photo/document attachments

3. **Mobile App**
   - Native iOS/Android app
   - Push notifications
   - Barcode scanning

4. **Analytics**
   - On-time performance dashboard
   - Carrier performance metrics
   - Route analysis
   - Delay root cause analysis

---

## 13. Security Considerations

- Authentication required for all pages
- Authorization checks for update operations
- Input validation on all form fields
- SQL prepared statements
- XSS/CSRF protection
- Activity logging for all updates
- Data encryption for sensitive fields
- Rate limiting on API endpoints

---

## 14. Performance Targets

- Dashboard load: < 2 seconds
- Auto-refresh interval: 30 seconds
- API response time: < 500ms
- Support 1000+ active shipments
- Timeline view: Show last 50 updates
- Search indexing on freight#, container#, status

---

**Document End**
