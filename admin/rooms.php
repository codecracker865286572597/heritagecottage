<?php
/**
 * Room Types & Physical Rooms Management
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/operations_functions.php';

// Strictly enforce authentication before processing any requests
require_admin_login(['admin', 'manager', 'receptionist']);
$currentAdmin = get_current_admin();

$action = $_GET['action'] ?? 'list';
$error = '';
$roomTypeId = (int)($_GET['id'] ?? 0);

// ==========================================
// HANDLE POST REQUESTS (MUTATIONS)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($submittedToken)) {
        set_flash('error', 'Security validation failed (invalid CSRF token). Action cancelled.');
        header('Location: rooms.php');
        exit;
    }

    // ------------------------------------------
    // ACTION: CREATE ROOM TYPE
    // ------------------------------------------
    if ($postAction === 'create_room_type') {
        $typeName = trim($_POST['type_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = filter_var($_POST['price_per_night'] ?? '', FILTER_VALIDATE_FLOAT);
        $maxGuests = filter_var($_POST['max_guests'] ?? '', FILTER_VALIDATE_INT);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (empty($typeName)) {
            $error = 'Please enter a room category name.';
        } elseif ($price === false || $price < 0) {
            $error = 'Please enter a valid non-negative price per night.';
        } elseif ($maxGuests === false || $maxGuests < 1) {
            $error = 'Maximum guests must be at least 1 person.';
        } else {
            try {
                // Check uniqueness of type_name
                $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM room_types WHERE type_name = :type_name');
                $checkStmt->execute([':type_name' => $typeName]);
                if ($checkStmt->fetchColumn() > 0) {
                    $error = 'A room category with this name already exists. Please choose a unique name.';
                } else {
                    $stmt = $pdo->prepare('
                        INSERT INTO room_types (type_name, description, price_per_night, max_guests, is_active)
                        VALUES (:type_name, :description, :price_per_night, :max_guests, :is_active)
                    ');
                    $stmt->execute([
                        ':type_name' => $typeName,
                        ':description' => $description,
                        ':price_per_night' => $price,
                        ':max_guests' => $maxGuests,
                        ':is_active' => $isActive
                    ]);

                    set_flash('success', 'Room category "' . $typeName . '" created successfully!');
                    header('Location: rooms.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Create room type error: ' . $e->getMessage());
                $error = 'Database error while creating room type: ' . $e->getMessage();
            }
        }
    }

    // ------------------------------------------
    // ACTION: UPDATE ROOM TYPE
    // ------------------------------------------
    elseif ($postAction === 'update_room_type') {
        $targetId = (int)($_POST['room_type_id'] ?? 0);
        $typeName = trim($_POST['type_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price = filter_var($_POST['price_per_night'] ?? '', FILTER_VALIDATE_FLOAT);
        $maxGuests = filter_var($_POST['max_guests'] ?? '', FILTER_VALIDATE_INT);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($targetId <= 0) {
            $error = 'Invalid room category ID.';
        } elseif (empty($typeName)) {
            $error = 'Please enter a room category name.';
        } elseif ($price === false || $price < 0) {
            $error = 'Please enter a valid price per night.';
        } elseif ($maxGuests === false || $maxGuests < 1) {
            $error = 'Maximum guests must be at least 1.';
        } else {
            try {
                // Check if name is taken by another room category
                $checkStmt = $pdo->prepare('
                    SELECT COUNT(*) FROM room_types 
                    WHERE type_name = :type_name AND room_type_id != :room_type_id
                ');
                $checkStmt->execute([
                    ':type_name' => $typeName,
                    ':room_type_id' => $targetId
                ]);
                if ($checkStmt->fetchColumn() > 0) {
                    $error = 'Another room category is already using that name. Please choose a unique name.';
                } else {
                    $stmt = $pdo->prepare('
                        UPDATE room_types
                        SET type_name = :type_name,
                            description = :description,
                            price_per_night = :price_per_night,
                            max_guests = :max_guests,
                            is_active = :is_active
                        WHERE room_type_id = :room_type_id
                    ');
                    $stmt->execute([
                        ':type_name' => $typeName,
                        ':description' => $description,
                        ':price_per_night' => $price,
                        ':max_guests' => $maxGuests,
                        ':is_active' => $isActive,
                        ':room_type_id' => $targetId
                    ]);

                    set_flash('success', 'Room category "' . $typeName . '" updated successfully!');
                    header('Location: rooms.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Update room type error: ' . $e->getMessage());
                $error = 'Database error while updating room type.';
            }
        }
    }

    // ------------------------------------------
    // ACTION: TOGGLE ACTIVE / INACTIVE STATUS
    // ------------------------------------------
    elseif ($postAction === 'toggle_status') {
        $targetId = (int)($_POST['room_type_id'] ?? 0);
        if ($targetId > 0) {
            try {
                $stmt = $pdo->prepare('
                    UPDATE room_types 
                    SET is_active = IF(is_active = 1, 0, 1) 
                    WHERE room_type_id = :id
                ');
                $stmt->execute([':id' => $targetId]);
                set_flash('success', 'Room category status toggled successfully.');
            } catch (PDOException $e) {
                error_log('Toggle status error: ' . $e->getMessage());
                set_flash('error', 'Failed to toggle status.');
            }
        }
        header('Location: rooms.php');
        exit;
    }

    // ------------------------------------------
    // ACTION: ADD PHYSICAL ROOM NUMBER
    // ------------------------------------------
    elseif ($postAction === 'add_physical_room') {
        $targetTypeId = (int)($_POST['room_type_id'] ?? 0);
        $roomNumber = trim($_POST['room_number'] ?? '');
        $status = $_POST['status'] ?? 'active';
        $notes = trim($_POST['notes'] ?? '');

        if ($targetTypeId <= 0 || empty($roomNumber)) {
            set_flash('error', 'Room number is required.');
        } else {
            try {
                $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_number = :room_number');
                $checkStmt->execute([':room_number' => $roomNumber]);
                if ($checkStmt->fetchColumn() > 0) {
                    set_flash('error', 'Room number "' . $roomNumber . '" already exists.');
                } else {
                    $stmt = $pdo->prepare('
                        INSERT INTO rooms (room_number, room_type_id, status, notes)
                        VALUES (:room_number, :room_type_id, :status, :notes)
                    ');
                    $stmt->execute([
                        ':room_number' => $roomNumber,
                        ':room_type_id' => $targetTypeId,
                        ':status' => $status,
                        ':notes' => $notes
                    ]);
                    set_flash('success', 'Physical room ' . $roomNumber . ' added successfully.');
                }
            } catch (PDOException $e) {
                error_log('Add physical room error: ' . $e->getMessage());
                set_flash('error', 'Failed to add room.');
            }
        }
        header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
        exit;
    }

    // ------------------------------------------
    // ACTION: UPDATE PHYSICAL ROOM STATUS
    // ------------------------------------------
    elseif ($postAction === 'update_physical_room_status') {
        if (!is_authorized(['admin', 'manager'])) {
            set_flash('error', 'Access denied. Only administrators and managers can change room operational status.');
            header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
            exit;
        }
        $targetRoomId = (int)($_POST['room_id'] ?? 0);
        $targetTypeId = (int)($_POST['room_type_id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'active';

        if ($targetRoomId > 0) {
            $res = update_room_operational_status($pdo, $targetRoomId, $newStatus, (int)$currentAdmin['admin_id']);
            set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Room status updated to ' . ucfirst($newStatus) . '.' : ($res['error'] ?? 'Failed to update room status.'));
        }
        header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
        exit;
    }

    // ------------------------------------------
    // ACTION: DEACTIVATE ROOM
    // ------------------------------------------
    elseif ($postAction === 'deactivate_room') {
        if (!is_authorized(['admin'])) {
            set_flash('error', 'Access denied. Only administrators can deactivate rooms.');
            header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
            exit;
        }
        $targetRoomId = (int)($_POST['room_id'] ?? 0);
        $targetTypeId = (int)($_POST['room_type_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        if ($targetRoomId > 0) {
            $res = deactivate_room($pdo, $targetRoomId, (int)$currentAdmin['admin_id'], $notes);
            set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Room ' . ($res['room_number'] ?? '') . ' deactivated.' : ($res['error'] ?? 'Failed to deactivate room.'));
        }
        header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
        exit;
    }

    // ------------------------------------------
    // ACTION: REACTIVATE ROOM
    // ------------------------------------------
    elseif ($postAction === 'reactivate_room') {
        if (!is_authorized(['admin'])) {
            set_flash('error', 'Access denied. Only administrators can reactivate rooms.');
            header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
            exit;
        }
        $targetRoomId = (int)($_POST['room_id'] ?? 0);
        $targetTypeId = (int)($_POST['room_type_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        if ($targetRoomId > 0) {
            $res = reactivate_room($pdo, $targetRoomId, (int)$currentAdmin['admin_id'], $notes);
            set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Room ' . ($res['room_number'] ?? '') . ' reactivated.' : ($res['error'] ?? 'Failed to reactivate room.'));
        }
        header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
        exit;
    }

    // ------------------------------------------
    // ACTION: PERMANENTLY DELETE ROOM
    // ------------------------------------------
    elseif ($postAction === 'delete_room') {
        if (!is_authorized(['admin'])) {
            set_flash('error', 'Access denied. Only administrators can permanently delete rooms.');
            header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
            exit;
        }
        $targetRoomId = (int)($_POST['room_id'] ?? 0);
        $targetTypeId = (int)($_POST['room_type_id'] ?? 0);
        if ($targetRoomId > 0) {
            $res = delete_room($pdo, $targetRoomId, (int)$currentAdmin['admin_id']);
            set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Room ' . ($res['room_number'] ?? '') . ' permanently deleted.' : ($res['error'] ?? 'Failed to delete room.'));
        }
        header('Location: rooms.php');
        exit;
    }

    // ------------------------------------------
    // ACTION: EDIT ROOM NUMBER
    // ------------------------------------------
    elseif ($postAction === 'update_room_number') {
        if (!is_authorized(['admin'])) {
            set_flash('error', 'Access denied. Only administrators can edit room numbers.');
            header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
            exit;
        }
        $targetRoomId = (int)($_POST['room_id'] ?? 0);
        $targetTypeId = (int)($_POST['room_type_id'] ?? 0);
        $newRoomNumber = trim($_POST['new_room_number'] ?? '');
        if ($targetRoomId > 0 && $newRoomNumber !== '') {
            $res = update_room_number($pdo, $targetRoomId, $newRoomNumber, (int)$currentAdmin['admin_id']);
            set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Room number updated to ' . $res['room_number'] . '.' : ($res['error'] ?? 'Failed to update room number.'));
        }
        header('Location: rooms.php?action=manage_rooms&id=' . $targetTypeId);
        exit;
    }
}

// ==========================================
// RENDER SPECIFIC ACTION VIEWS
// ==========================================

$pageTitle = 'Room Management';
require_once __DIR__ . '/../includes/admin_header.php';

// ------------------------------------------
// VIEW: NEW OR EDIT FORM
// ------------------------------------------
if ($action === 'new' || $action === 'edit'):
    $editType = [
        'room_type_id' => 0,
        'type_name' => '',
        'description' => '',
        'price_per_night' => '',
        'max_guests' => 2,
        'is_active' => 1
    ];

    if ($action === 'edit') {
        if ($roomTypeId <= 0) {
            set_flash('error', 'Invalid room category selected.');
            header('Location: rooms.php');
            exit;
        }

        $stmt = $pdo->prepare('SELECT * FROM room_types WHERE room_type_id = :id');
        $stmt->execute([':id' => $roomTypeId]);
        $fetched = $stmt->fetch();
        if (!$fetched) {
            set_flash('error', 'Room category not found.');
            header('Location: rooms.php');
            exit;
        }
        $editType = $fetched;
    }
?>

    <div class="card" style="max-width: 800px; margin: 0 auto;">
        <div class="card-header">
            <h2><?= $action === 'edit' ? 'Edit Room Category: ' . e($editType['type_name']) : 'Add New Room Category' ?></h2>
            <a href="rooms.php" class="btn-secondary btn-sm">&larr; Back to Categories</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="flash-alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <form action="rooms.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $action === 'edit' ? 'update_room_type' : 'create_room_type' ?>">
            <?php if ($action === 'edit'): ?>
                <input type="hidden" name="room_type_id" value="<?= (int)$editType['room_type_id'] ?>">
            <?php endif; ?>

            <div style="margin-bottom: 20px;">
                <label style="display:block; font-weight:600; margin-bottom: 6px;">Category Name *</label>
                <input 
                    type="text" 
                    name="type_name" 
                    required 
                    value="<?= e($_POST['type_name'] ?? $editType['type_name']) ?>" 
                    placeholder="e.g. Heritage Suite, Deluxe Garden Room, Standard Double"
                    style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem;"
                >
                <small style="color: var(--muted); font-size: 0.8rem;">A unique, descriptive name that guests see when browsing rooms.</small>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <label style="display:block; font-weight:600; margin-bottom: 6px;">Nightly Rate (TZS) *</label>
                    <input 
                        type="number" 
                        step="0.01" 
                        min="0" 
                        name="price_per_night" 
                        required 
                        value="<?= e($_POST['price_per_night'] ?? $editType['price_per_night']) ?>" 
                        placeholder="e.g. 75000"
                        style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem;"
                    >
                    <small style="color: var(--muted); font-size: 0.8rem;">Price per night in Tanzanian Shillings (or configured currency).</small>
                </div>

                <div>
                    <label style="display:block; font-weight:600; margin-bottom: 6px;">Maximum Guest Capacity *</label>
                    <input 
                        type="number" 
                        min="1" 
                        max="20" 
                        name="max_guests" 
                        required 
                        value="<?= e($_POST['max_guests'] ?? $editType['max_guests']) ?>" 
                        placeholder="2"
                        style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem;"
                    >
                    <small style="color: var(--muted); font-size: 0.8rem;">Maximum number of guests accommodated in this room.</small>
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <label style="display:block; font-weight:600; margin-bottom: 6px;">Description</label>
                <textarea 
                    name="description" 
                    rows="4" 
                    placeholder="Describe bed configuration, views, bathroom amenities, balcony, etc."
                    style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem; line-height: 1.5;"
                ><?= e($_POST['description'] ?? $editType['description']) ?></textarea>
            </div>

            <div style="margin-bottom: 28px;">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 500;">
                    <input 
                        type="checkbox" 
                        name="is_active" 
                        value="1" 
                        style="width: 18px; height: 18px; accent-color: var(--admin-primary);"
                        <?= (isset($_POST['is_active']) ? $_POST['is_active'] : $editType['is_active']) ? 'checked' : '' ?>
                    >
                    <span><strong>Active & Bookable</strong> — When checked, this room type is visible to guests and bookable online.</span>
                </label>
            </div>

            <div style="display: flex; gap: 12px; align-items: center;">
                <button type="submit" class="btn-primary">
                    <?= $action === 'edit' ? 'Save Changes' : 'Create Room Category' ?>
                </button>
                <a href="rooms.php" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>

<?php
// ------------------------------------------
// VIEW: MANAGE PHYSICAL ROOMS FOR A TYPE
// ------------------------------------------
elseif ($action === 'manage_rooms'):
    if ($roomTypeId <= 0) {
        set_flash('error', 'Invalid room category selected.');
        header('Location: rooms.php');
        exit;
    }

    $stmt = $pdo->prepare('SELECT * FROM room_types WHERE room_type_id = :id');
    $stmt->execute([':id' => $roomTypeId]);
    $currentType = $stmt->fetch();

    if (!$currentType) {
        set_flash('error', 'Room category not found.');
        header('Location: rooms.php');
        exit;
    }

    // Fetch physical rooms with booking and occupancy context for deletion eligibility
    $stmt = $pdo->prepare('
        SELECT r.*,
            (SELECT COUNT(*) FROM booking_rooms br WHERE br.room_id = r.room_id) AS booking_refs,
            (SELECT COUNT(*) FROM booking_rooms br
             JOIN bookings b ON b.booking_id = br.booking_id
             WHERE br.room_id = r.room_id AND b.booking_status = "checked_in") AS occupied_count
        FROM rooms r
        WHERE r.room_type_id = :id
        ORDER BY r.room_number ASC
    ');
    $stmt->execute([':id' => $roomTypeId]);
    $physicalRooms = $stmt->fetchAll();
?>

    <div class="card">
        <div class="card-header">
            <div>
                <h2>Physical Rooms — <?= e($currentType['type_name']) ?></h2>
                <p style="color: var(--muted); font-size: 0.88rem; margin-top: 4px;">
                    Manage physical doors/units assigned to this category (Rate: <?= format_price($currentType['price_per_night']) ?> / night)
                </p>
            </div>
            <a href="rooms.php" class="btn-secondary btn-sm">&larr; Back to All Categories</a>
        </div>

        <!-- Add New Physical Room Form -->
        <div style="background: #FAFAF8; border: 1px dashed rgba(0,0,0,0.15); border-radius: 8px; padding: 18px; margin-bottom: 24px;">
            <h3 style="font-size: 1rem; color: var(--admin-primary); margin-bottom: 12px;">+ Add Individual Room Unit</h3>
            <form action="rooms.php" method="POST" style="display: flex; gap: 14px; flex-wrap: wrap; align-items: flex-end;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_physical_room">
                <input type="hidden" name="room_type_id" value="<?= (int)$currentType['room_type_id'] ?>">

                <div style="flex: 1; min-width: 140px;">
                    <label style="display:block; font-size: 0.82rem; font-weight: 600; margin-bottom: 4px;">Room Number *</label>
                    <input 
                        type="text" 
                        name="room_number" 
                        required 
                        placeholder="e.g. 101, C-02, Villa 1"
                        style="width: 100%; padding: 8px 12px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 6px; font-size: 0.9rem;"
                    >
                </div>

                <div style="width: 160px;">
                    <label style="display:block; font-size: 0.82rem; font-weight: 600; margin-bottom: 4px;">Initial Status</label>
                    <select name="status" style="width: 100%; padding: 8px 12px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 6px; font-size: 0.9rem;">
                        <option value="active">Active (Ready)</option>
                        <option value="maintenance">Maintenance</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>

                <div style="flex: 2; min-width: 200px;">
                    <label style="display:block; font-size: 0.82rem; font-weight: 600; margin-bottom: 4px;">Internal Notes (Optional)</label>
                    <input 
                        type="text" 
                        name="notes" 
                        placeholder="e.g. Ground floor near courtyard, renovated Nov 2026"
                        style="width: 100%; padding: 8px 12px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 6px; font-size: 0.9rem;"
                    >
                </div>

                <button type="submit" class="btn-primary" style="padding: 9px 16px;">Add Room</button>
            </form>
        </div>

        <!-- List of existing physical rooms -->
        <?php if (empty($physicalRooms)): ?>
            <p style="color: var(--muted); text-align: center; padding: 30px;">
                No physical rooms added for this category yet. Add your first room number above.
            </p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.92rem; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted);">
                            <th style="padding: 10px 14px;">Room Number</th>
                            <th style="padding: 10px 14px;">Current Status</th>
                            <th style="padding: 10px 14px;">Internal Notes</th>
                            <th style="padding: 10px 14px; text-align: right;">Edit Room Number</th>
                            <th style="padding: 10px 14px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($physicalRooms as $r): ?>
                            <tr style="border-bottom: 1px solid var(--admin-border);">
                                <td style="padding: 12px 14px; font-weight: 600; font-size: 1rem; color: var(--admin-primary);">
                                    <?= e($r['room_number']) ?>
                                </td>
                                <td style="padding: 12px 14px;">
                                    <?php if ($r['status'] === 'active'): ?>
                                        <span class="badge-status badge-active">Active</span>
                                    <?php elseif ($r['status'] === 'maintenance'): ?>
                                        <span class="badge-status badge-maintenance">Maintenance</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-inactive">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 12px 14px; color: var(--muted);">
                                    <?= !empty($r['notes']) ? e($r['notes']) : '<span style="color:#BDBDBD;">—</span>' ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: right;">
                                    <!-- Edit Room Number (admin only) -->
                                    <?php if (is_authorized(['admin'])): ?>
                                    <form action="rooms.php" method="POST" style="display: inline-block; margin-bottom: 6px;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_room_number">
                                        <input type="hidden" name="room_id" value="<?= (int)$r['room_id'] ?>">
                                        <input type="hidden" name="room_type_id" value="<?= (int)$currentType['room_type_id'] ?>">
                                        <input 
                                            type="text" 
                                            name="new_room_number" 
                                            value="<?= e($r['room_number']) ?>"
                                            placeholder="New number"
                                            style="width: 90px; padding: 4px 8px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 4px; font-size: 0.82rem;"
                                        >
                                        <button type="submit" class="btn-secondary btn-sm" style="padding: 4px 8px; font-size: 0.78rem;">Save</button>
                                    </form>
                                    <?php else: ?>
                                    <span style="font-size: 0.78rem; color: var(--muted);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: right;">
                                    <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                        <!-- Status dropdown (admin/manager only) -->
                                        <?php if (is_authorized(['admin', 'manager'])): ?>
                                        <form action="rooms.php" method="POST" style="display: inline-block;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_physical_room_status">
                                            <input type="hidden" name="room_id" value="<?= (int)$r['room_id'] ?>">
                                            <input type="hidden" name="room_type_id" value="<?= (int)$currentType['room_type_id'] ?>">
                                            <select 
                                                name="status" 
                                                onchange="this.form.submit()" 
                                                style="padding: 4px 6px; border-radius: 4px; font-size: 0.78rem; border: 1px solid rgba(0,0,0,0.15); cursor: pointer;"
                                            >
                                                <option value="active" <?= $r['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                                <option value="maintenance" <?= $r['status'] === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                                                <option value="inactive" <?= $r['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                            </select>
                                        </form>
                                        <?php else: ?>
                                        <span style="font-size: 0.78rem; color: var(--muted);"><?= ucfirst($r['status']) ?></span>
                                        <?php endif; ?>

                                        <!-- Deactivate / Reactivate (admin only) -->
                                        <?php if (is_authorized(['admin'])): ?>
                                        <?php if ($r['status'] !== 'inactive'): ?>
                                        <form action="rooms.php" method="POST" style="display: inline-block; margin-left: 4px;" onsubmit="return confirm('Deactivate room <?= e($r['room_number']) ?>? It will no longer be bookable, but can be reactivated later.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="deactivate_room">
                                            <input type="hidden" name="room_id" value="<?= (int)$r['room_id'] ?>">
                                            <input type="hidden" name="room_type_id" value="<?= (int)$currentType['room_type_id'] ?>">
                                            <button type="submit" class="btn-secondary btn-sm" style="padding: 4px 8px; font-size: 0.78rem; color: #B42318;">Deactivate</button>
                                        </form>
                                        <?php else: ?>
                                        <form action="rooms.php" method="POST" style="display: inline-block; margin-left: 4px;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reactivate_room">
                                            <input type="hidden" name="room_id" value="<?= (int)$r['room_id'] ?>">
                                            <input type="hidden" name="room_type_id" value="<?= (int)$currentType['room_type_id'] ?>">
                                            <button type="submit" class="btn-secondary btn-sm" style="padding: 4px 8px; font-size: 0.78rem; color: #027A48;">Reactivate</button>
                                        </form>
                                        <?php endif; ?>

                                        <!-- Permanently delete (admin only) -->
                                        <?php if ($r['status'] === 'inactive'): ?>
                                        <form action="rooms.php" method="POST" style="display: inline-block; margin-left: 4px;" onsubmit="return confirmRoomDelete(<?= (int)$r['room_id'] ?>, <?= e($r['room_number']) ?>, <?= (int)($r['booking_refs'] ?? 0) ?>, <?= (int)($r['occupied_count'] ?? 0) ?>);">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_room">
                                            <input type="hidden" name="room_id" value="<?= (int)$r['room_id'] ?>">
                                            <input type="hidden" name="room_type_id" value="<?= (int)$currentType['room_type_id'] ?>">
                                            <button type="submit" class="btn-secondary btn-sm" style="padding: 4px 8px; font-size: 0.78rem; color: #7F1D1D; background: #FEF2F2; border: 1px solid #FECACA;">Delete</button>
                                        </form>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php
// ------------------------------------------
// DEFAULT VIEW: LIST ALL ROOM TYPES
// ------------------------------------------
else:
    // Query all room types with photo and room counts
    $stmt = $pdo->query('
        SELECT 
            rt.*,
            COUNT(DISTINCT r.room_id) as total_rooms,
            COUNT(DISTINCT CASE WHEN r.status = "active" THEN r.room_id END) as active_rooms,
            COUNT(DISTINCT ri.image_id) as total_photos,
            (SELECT image_path FROM room_images WHERE room_type_id = rt.room_type_id AND is_primary = 1 LIMIT 1) as primary_image
        FROM room_types rt
        LEFT JOIN rooms r ON r.room_type_id = rt.room_type_id
        LEFT JOIN room_images ri ON ri.room_type_id = rt.room_type_id
        GROUP BY rt.room_type_id
        ORDER BY rt.created_at DESC
    ');
    $roomTypes = $stmt->fetchAll();
?>

    <div class="card">
        <div class="card-header">
            <div>
                <h2>Room Categories & Inventory</h2>
                <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
                    Configure hotel room suites, guest capacities, nightly rates, photos, and live availability.
                </p>
            </div>
            <a href="rooms.php?action=new" class="btn-primary">+ New Room Category</a>
        </div>

        <?php if (empty($roomTypes)): ?>
            <div style="text-align: center; padding: 50px 20px;">
                <p style="font-size: 1.1rem; color: var(--muted); margin-bottom: 12px;">
                    No room types configured yet.
                </p>
                <p style="font-size: 0.92rem; color: var(--muted); max-width: 500px; margin: 0 auto 24px;">
                    Begin by adding your hotel room types (e.g., Deluxe Room, Cottage Suite). You can upload photos and assign physical room numbers after creating each category.
                </p>
                <a href="rooms.php?action=new" class="btn-primary">+ Add First Room Category</a>
            </div>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.92rem; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted);">
                            <th style="padding: 12px 14px;">Photo</th>
                            <th style="padding: 12px 14px;">Category Name</th>
                            <th style="padding: 12px 14px;">Nightly Rate</th>
                            <th style="padding: 12px 14px;">Max Guests</th>
                            <th style="padding: 12px 14px;">Physical Units</th>
                            <th style="padding: 12px 14px;">Online Status</th>
                            <th style="padding: 12px 14px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roomTypes as $rt): ?>
                            <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: middle;">
                                <td style="padding: 12px 14px; width: 70px;">
                                    <?php if (!empty($rt['primary_image'])): ?>
                                        <img 
                                            src="../<?= e($rt['primary_image']) ?>" 
                                            alt="<?= e($rt['type_name']) ?>" 
                                            style="width: 60px; height: 45px; object-fit: cover; border-radius: 6px; border: 1px solid rgba(0,0,0,0.1);"
                                        >
                                    <?php else: ?>
                                        <div style="width: 60px; height: 45px; background: #EFECE6; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 0.68rem; color: var(--muted); text-align: center; border: 1px dashed rgba(0,0,0,0.15);">
                                            No photo
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td style="padding: 12px 14px;">
                                    <div style="font-weight: 600; font-size: 1rem; color: var(--text);">
                                        <?= e($rt['type_name']) ?>
                                    </div>
                                    <?php if (!empty($rt['description'])): ?>
                                        <div style="color: var(--muted); font-size: 0.82rem; max-width: 320px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                            <?= e($rt['description']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td style="padding: 12px 14px; color: var(--admin-primary); font-weight: 700; font-size: 0.98rem;">
                                    <?= format_price($rt['price_per_night']) ?>
                                </td>

                                <td style="padding: 12px 14px;">
                                    <?= (int)$rt['max_guests'] ?> guests
                                </td>

                                <td style="padding: 12px 14px;">
                                    <a href="rooms.php?action=manage_rooms&id=<?= (int)$rt['room_type_id'] ?>" style="text-decoration: none; color: var(--text);">
                                        <strong><?= (int)$rt['total_rooms'] ?></strong> rooms
                                        <span style="font-size: 0.78rem; color: var(--admin-success);">(<?= (int)$rt['active_rooms'] ?> active)</span>
                                    </a>
                                </td>

                                <td style="padding: 12px 14px;">
                                    <form action="rooms.php" method="POST" style="display: inline-block;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="room_type_id" value="<?= (int)$rt['room_type_id'] ?>">
                                        <button 
                                            type="submit" 
                                            class="badge-status <?= $rt['is_active'] ? 'badge-active' : 'badge-inactive' ?>"
                                            style="border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;"
                                            title="Click to toggle active/inactive status"
                                        >
                                            <?= $rt['is_active'] ? '● Active' : '○ Inactive' ?>
                                        </button>
                                    </form>
                                </td>

                                <td style="padding: 12px 14px; text-align: right;">
                                    <div style="display: inline-flex; gap: 6px;">
                                        <a href="rooms.php?action=manage_rooms&id=<?= (int)$rt['room_type_id'] ?>" class="btn-secondary btn-sm" title="Manage individual room units">
                                            Units (<?= (int)$rt['total_rooms'] ?>)
                                        </a>
                                        <a href="room-photos.php?id=<?= (int)$rt['room_type_id'] ?>" class="btn-secondary btn-sm" title="Upload and order photos">
                                            Photos (<?= (int)$rt['total_photos'] ?>)
                                        </a>
                                        <a href="rooms.php?action=edit&id=<?= (int)$rt['room_type_id'] ?>" class="btn-secondary btn-sm" title="Edit name, price and details">
                                            Edit
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<script>
function confirmRoomDelete(roomId, roomName, bookingRefs, occupiedCount) {
    var messages = [];
    if (occupiedCount > 0) {
        messages.push('Room ' + roomName + ' is currently occupied by a checked-in guest and cannot be deleted.');
    }
    if (bookingRefs > 0) {
        messages.push('Room ' + roomName + ' has ' + bookingRefs + ' existing booking record(s) and cannot be permanently deleted.');
    }
    if (messages.length > 0) {
        messages.push('Use "Deactivate" instead to temporarily remove the room from inventory.');
        alert(messages.join('\\n'));
        return false;
    }
    return confirm('PERMANENTLY delete room ' + roomName + '? This cannot be undone.');
}
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
