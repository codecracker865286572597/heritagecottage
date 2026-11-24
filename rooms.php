<?php
/**
 * Public Rooms & Suites Showcase
 * Heritage Cottage Hotel
 * 
 * Dynamically queries active room categories, nightly rates, and photographs
 * from the database while preserving 100% of the website's original visual identity.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

// Query all active room types along with their primary cover photograph
try {
    $stmt = $pdo->query('
        SELECT 
            rt.*,
            ri.image_path,
            ri.alt_text,
            (SELECT COUNT(*) FROM rooms WHERE room_type_id = rt.room_type_id AND status = "active") as active_rooms
        FROM room_types rt
        LEFT JOIN room_images ri ON ri.room_type_id = rt.room_type_id AND ri.is_primary = 1
        WHERE rt.is_active = 1
        ORDER BY rt.price_per_night ASC
    ');
    $roomTypes = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Error loading public rooms: ' . $e->getMessage());
    $roomTypes = [];
}

$pageTitle = 'Rooms';
$activePage = 'rooms';
$extraStyles = ['rooms.css'];
require_once __DIR__ . '/includes/header.php';
?>

    <main>
        <section class="hero rooms-hero">
            <div class="hero-content" data-animation="animate--scale-in">
                <h2>Rooms & Suites</h2>
                <p class="hero-sub">Discover thoughtfully designed rooms with modern comforts and timeless style. Select a room to view details or reserve online.</p>
            </div>
        </section>

        <section class="rooms-list container">
            <?php if (empty($roomTypes)): ?>
                <div style="text-align: center; padding: 60px 20px;">
                    <h3 style="font-family: 'Playfair Display', serif; color: var(--primary); margin-bottom: 12px;">Rooms Temporarily Unavailable</h3>
                    <p style="color: var(--muted); max-width: 500px; margin: 0 auto;">
                        Our room inventory is currently being updated. Please check back shortly or contact our reception desk for inquiries.
                    </p>
                </div>
            <?php else: ?>
                <div class="room-grid">
                    <?php foreach ($roomTypes as $index => $room): ?>
                        <?php 
                            // Default photo fallback if admin has not yet uploaded one
                            $photoPath = !empty($room['image_path']) ? $room['image_path'] : 'assets/images/1600/_DSC0293.jpg';
                            $altText = !empty($room['alt_text']) ? $room['alt_text'] : $room['type_name'];
                        ?>
                        <article class="room-card" data-animation="animate--fade-up">
                            <figure class="room-media">
                                <img 
                                    src="<?= e($photoPath) ?>" 
                                    loading="lazy" 
                                    decoding="async" 
                                    alt="<?= e($altText) ?>"
                                >
                            </figure>
                            <div class="card-body">
                                <h3><?= e($room['type_name']) ?></h3>
                                <p class="room-meta">
                                    Up to <?= (int)$room['max_guests'] ?> Guests &bull; 
                                    <strong style="color: var(--primary);"><?= format_price($room['price_per_night']) ?></strong> / night
                                </p>
                                <p class="room-desc">
                                    <?= nl2br(e($room['description'])) ?>
                                </p>
                                <div class="card-foot" style="margin-top: auto; padding-top: 14px;">
                                    <?php if ((int)$room['active_rooms'] > 0): ?>
                                        <a class="btn" href="book.php?room_type_id=<?= (int)$room['room_type_id'] ?>">Book Now</a>
                                    <?php else: ?>
                                        <span class="btn" style="opacity: 0.6; cursor: not-allowed; background: #EFECE6; border-color: rgba(0,0,0,0.15);" title="No room units registered yet">Unavailable</span>
                                    <?php endif; ?>
                                    <a href="gallery.html" style="color: var(--muted); font-size: 0.9rem; text-decoration: none; font-weight: 500;">
                                        View Gallery &rarr;
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="why container">
            <h2 class="section-title">Why stay with us?</h2>
            <p class="section-sub">Heritage Cottage Hotel combines historic charm with modern convenience: locally sourced breakfasts, personalized service, and quiet countryside setting.</p>
            <div class="benefits-grid">
                <div class="benefit">
                    <h4>Complimentary breakfast</h4>
                    <p>Fresh, local ingredients each morning.</p>
                </div>
                <div class="benefit">
                    <h4>Free Wi‑Fi</h4>
                    <p>Fast, reliable connection throughout the property.</p>
                </div>
                <div class="benefit">
                    <h4>24/7 Front desk</h4>
                    <p>Always available to help with recommendations or requests.</p>
                </div>
            </div>
        </section>
    </main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
