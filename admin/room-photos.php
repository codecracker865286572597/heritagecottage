<?php
/**
 * Room Photo Management
 * Heritage Cottage Hotel Management System
 * 
 * Handles secure image uploads, primary image designation, ordering and deletion.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Strictly enforce authentication before processing any photo actions
require_admin_login();

$roomTypeId = (int)($_GET['id'] ?? 0);
if ($roomTypeId <= 0) {
    set_flash('error', 'Please select a valid room category to manage photos.');
    header('Location: rooms.php');
    exit;
}

// Fetch room type details
$stmt = $pdo->prepare('SELECT * FROM room_types WHERE room_type_id = :id');
$stmt->execute([':id' => $roomTypeId]);
$roomType = $stmt->fetch();

if (!$roomType) {
    set_flash('error', 'Room category not found.');
    header('Location: rooms.php');
    exit;
}

// Ensure room upload directory exists
$uploadDir = __DIR__ . '/../assets/images/rooms/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// ==========================================
// HANDLE ACTIONS (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('error', 'Security validation failed (invalid CSRF token).');
        header('Location: room-photos.php?id=' . $roomTypeId);
        exit;
    }

    $action = $_POST['action'] ?? '';

    // ------------------------------------------
    // ACTION: UPLOAD NEW PHOTO
    // ------------------------------------------
    if ($action === 'upload_photo') {
        if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            $code = $_FILES['photo']['error'] ?? 'missing';
            set_flash('error', 'Photo upload failed. Error code: ' . $code);
        } else {
            $file = $_FILES['photo'];
            $maxFileSize = 8 * 1024 * 1024; // 8 MB limit

            if ($file['size'] > $maxFileSize) {
                set_flash('error', 'The uploaded photo is too large. Maximum allowed size is 8MB.');
            } else {
                // Verify MIME type using Fileinfo
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);

                $allowedMimes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                if (!array_key_exists($mimeType, $allowedMimes)) {
                    set_flash('error', 'Invalid image format (' . htmlspecialchars($mimeType) . '). Only JPG, PNG, and WebP are permitted.');
                } else {
                    $ext = $allowedMimes[$mimeType];
                    $safeFilename = 'room_' . $roomTypeId . '_' . bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
                    $targetPath = $uploadDir . $safeFilename;

                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        $relativePath = 'assets/images/rooms/' . $safeFilename;
                        $altText = trim($_POST['alt_text'] ?? ($roomType['type_name'] . ' photograph'));
                        $isPrimary = isset($_POST['is_primary']) ? 1 : 0;
                        $displayOrder = (int)($_POST['display_order'] ?? 0);

                        // If this is the very first photo for this room, make it primary automatically
                        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM room_images WHERE room_type_id = :id');
                        $countStmt->execute([':id' => $roomTypeId]);
                        if ($countStmt->fetchColumn() == 0) {
                            $isPrimary = 1;
                        }

                        // If marking as primary, clear any previous primary flag
                        if ($isPrimary === 1) {
                            $clearStmt = $pdo->prepare('UPDATE room_images SET is_primary = 0 WHERE room_type_id = :id');
                            $clearStmt->execute([':id' => $roomTypeId]);
                        }

                        $insertStmt = $pdo->prepare('
                            INSERT INTO room_images (room_type_id, image_path, alt_text, is_primary, display_order)
                            VALUES (:room_type_id, :image_path, :alt_text, :is_primary, :display_order)
                        ');
                        $insertStmt->execute([
                            ':room_type_id' => $roomTypeId,
                            ':image_path' => $relativePath,
                            ':alt_text' => $altText,
                            ':is_primary' => $isPrimary,
                            ':display_order' => $displayOrder
                        ]);

                        set_flash('success', 'Photograph uploaded and attached successfully.');
                    } else {
                        set_flash('error', 'Failed to save uploaded image file to server.');
                    }
                }
            }
        }
        header('Location: room-photos.php?id=' . $roomTypeId);
        exit;
    }

    // ------------------------------------------
    // ACTION: ATTACH EXISTING ASSET PHOTO
    // ------------------------------------------
    elseif ($action === 'attach_existing_asset') {
        $assetPath = trim($_POST['asset_path'] ?? '');
        $allowedPrefix = 'assets/images/';
        
        // Ensure path traversal cannot happen
        if (strpos($assetPath, $allowedPrefix) === 0 && !strpos($assetPath, '..')) {
            $altText = trim($_POST['alt_text'] ?? ($roomType['type_name'] . ' photograph'));
            $isPrimary = isset($_POST['is_primary']) ? 1 : 0;

            if ($isPrimary === 1) {
                $clearStmt = $pdo->prepare('UPDATE room_images SET is_primary = 0 WHERE room_type_id = :id');
                $clearStmt->execute([':id' => $roomTypeId]);
            }

            $insertStmt = $pdo->prepare('
                INSERT INTO room_images (room_type_id, image_path, alt_text, is_primary, display_order)
                VALUES (:room_type_id, :image_path, :alt_text, :is_primary, 0)
            ');
            $insertStmt->execute([
                ':room_type_id' => $roomTypeId,
                ':image_path' => $assetPath,
                ':alt_text' => $altText,
                ':is_primary' => $isPrimary
            ]);

            set_flash('success', 'Existing library photograph attached successfully.');
        } else {
            set_flash('error', 'Invalid asset path specified.');
        }
        header('Location: room-photos.php?id=' . $roomTypeId);
        exit;
    }

    // ------------------------------------------
    // ACTION: SET PRIMARY PHOTO
    // ------------------------------------------
    elseif ($action === 'set_primary') {
        $imageId = (int)($_POST['image_id'] ?? 0);
        if ($imageId > 0) {
            $clearStmt = $pdo->prepare('UPDATE room_images SET is_primary = 0 WHERE room_type_id = :id');
            $clearStmt->execute([':id' => $roomTypeId]);

            $setStmt = $pdo->prepare('UPDATE room_images SET is_primary = 1 WHERE image_id = :img_id AND room_type_id = :type_id');
            $setStmt->execute([':img_id' => $imageId, ':type_id' => $roomTypeId]);

            set_flash('success', 'Primary photograph updated.');
        }
        header('Location: room-photos.php?id=' . $roomTypeId);
        exit;
    }

    // ------------------------------------------
    // ACTION: DELETE PHOTO
    // ------------------------------------------
    elseif ($action === 'delete_photo') {
        $imageId = (int)($_POST['image_id'] ?? 0);
        if ($imageId > 0) {
            $imgStmt = $pdo->prepare('SELECT * FROM room_images WHERE image_id = :img_id AND room_type_id = :type_id');
            $imgStmt->execute([':img_id' => $imageId, ':type_id' => $roomTypeId]);
            $photo = $imgStmt->fetch();

            if ($photo) {
                // Delete physical file only if it was uploaded to assets/images/rooms/
                if (strpos($photo['image_path'], 'assets/images/rooms/') === 0) {
                    $realFile = __DIR__ . '/../' . $photo['image_path'];
                    if (file_exists($realFile)) {
                        @unlink($realFile);
                    }
                }

                $delStmt = $pdo->prepare('DELETE FROM room_images WHERE image_id = :img_id');
                $delStmt->execute([':img_id' => $imageId]);

                // If deleted photo was primary, elect the first remaining photo as primary
                if ($photo['is_primary']) {
                    $promoteStmt = $pdo->prepare('
                        UPDATE room_images 
                        SET is_primary = 1 
                        WHERE room_type_id = :type_id 
                        ORDER BY display_order ASC, image_id ASC 
                        LIMIT 1
                    ');
                    $promoteStmt->execute([':type_id' => $roomTypeId]);
                }

                set_flash('success', 'Photograph deleted successfully.');
            }
        }
        header('Location: room-photos.php?id=' . $roomTypeId);
        exit;
    }
}

// Fetch all photos for this room type
$photosStmt = $pdo->prepare('
    SELECT * FROM room_images 
    WHERE room_type_id = :id 
    ORDER BY is_primary DESC, display_order ASC, image_id ASC
');
$photosStmt->execute([':id' => $roomTypeId]);
$photos = $photosStmt->fetchAll();

// Find available existing photographs from assets/images/1600/ for quick selection
$libraryImages = [];
$assetsDir = __DIR__ . '/../assets/images/1600/';
if (is_dir($assetsDir)) {
    $files = scandir($assetsDir);
    foreach ($files as $f) {
        if (preg_match('/\.(jpg|jpeg|png|webp)$/i', $f)) {
            $libraryImages[] = 'assets/images/1600/' . $f;
        }
    }
}

$pageTitle = 'Room Photographs';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2>Manage Photographs — <?= e($roomType['type_name']) ?></h2>
            <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
                Upload room gallery photos and designate the primary cover image shown on room cards.
            </p>
        </div>
        <a href="rooms.php" class="btn-secondary btn-sm">&larr; Back to Room Categories</a>
    </div>

    <!-- Upload New Photo Section -->
    <div style="background: #FAFAF8; border: 1.5px dashed rgba(0,0,0,0.15); border-radius: 10px; padding: 22px; margin-bottom: 30px;">
        <h3 style="font-size: 1.05rem; color: var(--admin-primary); margin-bottom: 14px;">
            + Upload New Room Photograph
        </h3>
        
        <form action="room-photos.php?id=<?= (int)$roomTypeId ?>" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_photo">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px; margin-bottom: 16px;">
                <div>
                    <label style="display:block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">Select Image File * (JPG, PNG, WebP &le; 8MB)</label>
                    <input 
                        type="file" 
                        name="photo" 
                        accept="image/jpeg,image/png,image/webp" 
                        required 
                        style="width: 100%; padding: 8px; border: 1px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.88rem; background: #FFF;"
                    >
                </div>

                <div>
                    <label style="display:block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px;">Alt Description (for Accessibility & SEO)</label>
                    <input 
                        type="text" 
                        name="alt_text" 
                        placeholder="e.g. Spacious king size bed with wooden nightstands"
                        style="width: 100%; padding: 9px 12px; border: 1px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.88rem;"
                    >
                </div>
            </div>

            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.9rem;">
                    <input type="checkbox" name="is_primary" value="1" style="width: 17px; height: 17px; accent-color: var(--admin-primary);">
                    <span>Make this the <strong>Primary Cover Photo</strong></span>
                </label>

                <button type="submit" class="btn-primary" style="padding: 10px 20px;">Upload & Attach Photo</button>
            </div>
        </form>
    </div>

    <!-- Current Room Photos Gallery -->
    <h3 style="font-size: 1.15rem; color: var(--admin-primary); margin-bottom: 16px;">
        Current Attached Photographs (<?= count($photos) ?>)
    </h3>

    <?php if (empty($photos)): ?>
        <div style="text-align: center; padding: 40px; color: var(--muted); background: #FAF9F5; border-radius: 8px;">
            <p style="font-size: 1rem; margin-bottom: 12px;">No photographs have been attached to this room category yet.</p>
            <p style="font-size: 0.88rem;">Upload an image file above, or select from existing hotel photographs below.</p>
        </div>
    <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 20px; margin-bottom: 30px;">
            <?php foreach ($photos as $img): ?>
                <div style="background: #FFFFFF; border: 1px solid var(--admin-border); border-radius: 10px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,0.04); position: relative;">
                    
                    <div style="position: relative; height: 180px; background: #222;">
                        <img 
                            src="../<?= e($img['image_path']) ?>" 
                            alt="<?= e($img['alt_text']) ?>" 
                            style="width: 100%; height: 100%; object-fit: cover; display: block;"
                        >
                        <?php if ($img['is_primary']): ?>
                            <span style="position: absolute; top: 10px; left: 10px; background: var(--admin-accent); color: #FFF; font-size: 0.75rem; font-weight: 700; padding: 4px 10px; border-radius: 4px; text-transform: uppercase; letter-spacing: 0.5px; box-shadow: 0 2px 6px rgba(0,0,0,0.3);">
                                ★ Primary Cover
                            </span>
                        <?php endif; ?>
                    </div>

                    <div style="padding: 14px;">
                        <p style="font-size: 0.82rem; color: var(--muted); margin-bottom: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= e($img['alt_text']) ?>">
                            <strong>Alt:</strong> <?= !empty($img['alt_text']) ? e($img['alt_text']) : '<span style="color:#BDBDBD;">None</span>' ?>
                        </p>

                        <div style="display: flex; gap: 8px; justify-content: space-between; align-items: center; border-top: 1px solid rgba(0,0,0,0.06); padding-top: 10px;">
                            <?php if (!$img['is_primary']): ?>
                                <form action="room-photos.php?id=<?= (int)$roomTypeId ?>" method="POST" style="display: inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="set_primary">
                                    <input type="hidden" name="image_id" value="<?= (int)$img['image_id'] ?>">
                                    <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.78rem;">Set as Primary</button>
                                </form>
                            <?php else: ?>
                                <span style="font-size: 0.8rem; color: var(--admin-success); font-weight: 600;">Active Cover</span>
                            <?php endif; ?>

                            <form action="room-photos.php?id=<?= (int)$roomTypeId ?>" method="POST" onsubmit="return confirm('Are you sure you want to delete this photograph?');" style="display: inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_photo">
                                <input type="hidden" name="image_id" value="<?= (int)$img['image_id'] ?>">
                                <button type="submit" class="btn-secondary btn-sm btn-danger" style="font-size: 0.78rem;">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Attach from existing hotel website photographs library -->
    <?php if (!empty($libraryImages)): ?>
        <details style="margin-top: 30px; background: #FAF9F5; border: 1px solid var(--admin-border); border-radius: 8px; padding: 16px;">
            <summary style="font-weight: 600; color: var(--admin-primary); cursor: pointer; font-size: 0.95rem;">
                &plus; Attach from Existing Hotel Photography Library (<?= count($libraryImages) ?> images available)
            </summary>
            <div style="margin-top: 16px;">
                <p style="font-size: 0.85rem; color: var(--muted); margin-bottom: 14px;">
                    Select an existing high-resolution photograph already present in the website's assets directory:
                </p>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 12px; max-height: 380px; overflow-y: auto; padding-right: 8px;">
                    <?php foreach ($libraryImages as $libPath): ?>
                        <form action="room-photos.php?id=<?= (int)$roomTypeId ?>" method="POST" style="border: 1px solid rgba(0,0,0,0.1); border-radius: 6px; overflow: hidden; background: #FFF; text-align: center; padding-bottom: 8px;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="attach_existing_asset">
                            <input type="hidden" name="asset_path" value="<?= e($libPath) ?>">
                            <input type="hidden" name="alt_text" value="<?= e($roomType['type_name']) ?>">
                            <img src="../<?= e($libPath) ?>" alt="" style="width: 100%; height: 90px; object-fit: cover; display: block; margin-bottom: 6px;">
                            <span style="font-size: 0.68rem; color: var(--muted); display: block; margin-bottom: 6px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding: 0 4px;">
                                <?= basename($libPath) ?>
                            </span>
                            <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.72rem; padding: 3px 8px;">Attach &rarr;</button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        </details>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
