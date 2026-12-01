<?php
/**
 * Guest Online Reservation
 * Heritage Cottage Hotel
 * 
 * Allows guests to reserve rooms without requiring account registration.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/booking_functions.php';
require_once __DIR__ . '/includes/notification_functions.php';

$error = '';
$preselectedRoomTypeId = (int)($_GET['room_type_id'] ?? 0);
$checkInDate = $_GET['check_in'] ?? date('Y-m-d');
$checkOutDate = $_GET['check_out'] ?? date('Y-m-d', strtotime('+1 day'));

// Fetch all active room categories along with physical room inventory counts
try {
    $stmt = $pdo->query('
        SELECT 
            rt.*,
            (SELECT image_path FROM room_images WHERE room_type_id = rt.room_type_id AND is_primary = 1 LIMIT 1) as primary_image,
            (SELECT COUNT(*) FROM rooms WHERE room_type_id = rt.room_type_id AND status = "active") as active_units
        FROM room_types rt
        WHERE rt.is_active = 1
        ORDER BY rt.price_per_night ASC
    ');
    $allRoomTypes = $stmt->fetchAll();

    // Fetch active payment methods configured by management
    $pmStmt = $pdo->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY display_order ASC');
    $paymentMethods = $pmStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Error loading room types or payment methods for booking: ' . $e->getMessage());
    $allRoomTypes = [];
    $paymentMethods = [];
}

// ==========================================
// HANDLE FORM SUBMISSION (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($submittedToken)) {
        $error = 'Security validation failed (invalid CSRF token). Please resubmit the form.';
    } else {
        $selectedTypeId = (int)($_POST['room_type_id'] ?? 0);
        $checkIn        = trim($_POST['check_in'] ?? '');
        $checkOut       = trim($_POST['check_out'] ?? '');
        $guestName      = trim($_POST['guest_name'] ?? '');
        $guestEmail     = trim($_POST['guest_email'] ?? '');
        $guestPhone     = trim($_POST['guest_phone'] ?? '');
        $numGuests      = (int)($_POST['number_of_guests'] ?? 1);
        $requests       = trim($_POST['special_requests'] ?? '');
        $paymentChoice  = trim($_POST['payment_choice'] ?? 'pay_at_hotel');

        // Validation
        if ($selectedTypeId <= 0) {
            $error = 'Please select a room category.';
        } elseif (empty($guestName)) {
            $error = 'Please enter your full name.';
        } elseif (!filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address for your booking confirmation.';
        } elseif (empty($guestPhone)) {
            $error = 'Please provide a phone number where we can reach you.';
        } elseif ($numGuests < 1) {
            $error = 'Number of guests must be at least 1 person.';
        } else {
            // Process the reservation using transaction
            $reservationResult = create_guest_reservation($pdo, [
                'room_type_id'      => $selectedTypeId,
                'check_in'          => $checkIn,
                'check_out'         => $checkOut,
                'guest_name'        => $guestName,
                'guest_email'       => $guestEmail,
                'guest_phone'       => $guestPhone,
                'number_of_guests'  => $numGuests,
                'special_requests'  => $requests
            ]);

            if ($reservationResult['success']) {
                // Store preference in session for confirmation screen
                $_SESSION['last_payment_choice'] = $paymentChoice;

                // Module 4: Send booking confirmation notification (non-fatal – never blocks booking)
                try {
                    send_booking_confirmation($pdo, (int)$reservationResult['booking_id']);
                } catch (Throwable $notifEx) {
                    error_log('Booking confirmation notification error: ' . $notifEx->getMessage());
                }

                header('Location: booking-confirmation.php?ref=' . urlencode($reservationResult['booking_reference']));
                exit;
            } else {
                $error = $reservationResult['error'];
            }
        }
    }
}

$pageTitle = 'Book Your Stay';
$activePage = 'rooms';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .book-hero {
        min-height: 38vh;
        background: linear-gradient(180deg, rgba(35,59,43,0.65), rgba(35,59,43,0.35)), url('assets/images/1600/_DSC0295.jpg') center/cover no-repeat;
        padding-top: 100px;
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        color: #FFFFFF;
    }
    .book-hero h2 {
        font-family: 'Playfair Display', serif;
        font-size: clamp(2rem, 4vw, 2.8rem);
        margin-bottom: 8px;
    }
    .book-container {
        max-width: 1100px;
        margin: -50px auto 70px;
        padding: 0 20px;
        position: relative;
        z-index: 10;
    }
    .book-layout {
        display: grid;
        grid-template-columns: 1.4fr 1fr;
        gap: 30px;
    }
    .booking-card {
        background: var(--surface);
        border-radius: 14px;
        box-shadow: 0 15px 40px rgba(41,74,54,0.08);
        border: 1px solid rgba(0,0,0,0.06);
        padding: 32px;
    }
    .form-section-title {
        font-family: 'Playfair Display', serif;
        font-size: 1.25rem;
        color: var(--primary);
        margin-bottom: 18px;
        padding-bottom: 8px;
        border-bottom: 2px solid rgba(181,138,67,0.25);
    }
    .form-group {
        margin-bottom: 18px;
    }
    .form-group label {
        display: block;
        font-size: 0.88rem;
        font-weight: 600;
        color: var(--text);
        margin-bottom: 6px;
    }
    .form-input, .form-select, .form-textarea {
        width: 100%;
        padding: 11px 14px;
        font-size: 0.95rem;
        font-family: inherit;
        color: var(--text);
        background: #FAFAF8;
        border: 1.5px solid rgba(0,0,0,0.12);
        border-radius: 8px;
        transition: all 0.2s ease;
    }
    .form-input:focus, .form-select:focus, .form-textarea:focus {
        outline: none;
        background: #FFFFFF;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(41,74,54,0.12);
    }
    .grid-2col {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }
    .summary-card {
        background: #FAF9F5;
        border: 1px solid rgba(41,74,54,0.12);
        border-radius: 12px;
        padding: 24px;
        height: fit-content;
        position: sticky;
        top: 90px;
    }
    .summary-title {
        font-family: 'Playfair Display', serif;
        font-size: 1.3rem;
        color: var(--primary);
        margin-bottom: 16px;
    }
    .summary-row {
        display: flex;
        justify-content: space-between;
        margin-bottom: 10px;
        font-size: 0.92rem;
        color: var(--muted);
    }
    .summary-row strong {
        color: var(--text);
    }
    .summary-total {
        border-top: 2px dashed rgba(0,0,0,0.15);
        margin-top: 16px;
        padding-top: 14px;
        font-size: 1.15rem;
        font-weight: 700;
        color: var(--primary);
    }
    .btn-submit-booking {
        width: 100%;
        padding: 15px;
        background: var(--primary);
        color: #FFFFFF;
        border: none;
        border-radius: 9px;
        font-size: 1.05rem;
        font-weight: 700;
        font-family: inherit;
        cursor: pointer;
        transition: all 0.2s ease;
        margin-top: 10px;
    }
    .btn-submit-booking:hover {
        background: var(--accent);
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(181,138,67,0.25);
    }
    .alert-error {
        background: #FDEDED;
        color: #A31B1B;
        border: 1px solid #F5C2C2;
        padding: 14px;
        border-radius: 8px;
        margin-bottom: 22px;
        font-size: 0.92rem;
    }
    .radio-option {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 14px;
        border: 1.5px solid rgba(0,0,0,0.12);
        border-radius: 8px;
        margin-bottom: 10px;
        cursor: pointer;
        background: #FFF;
    }
    .radio-option input {
        width: 18px;
        height: 18px;
        accent-color: var(--primary);
    }
    @media (max-width: 850px) {
        .book-layout {
            grid-template-columns: 1fr;
        }
        .summary-card {
            position: static;
        }
    }
</style>

<main>
    <section class="book-hero">
        <div class="container" data-animation="animate--scale-in">
            <h2>Reserve Your Stay</h2>
            <p>Direct booking at Heritage Cottage Hotel with instant reservation confirmation</p>
        </div>
    </section>

    <div class="book-container">
        <div class="book-layout">

            <!-- Reservation Form -->
            <div class="booking-card" data-animation="animate--fade-up">
                <?php if (!empty($error)): ?>
                    <div class="alert-error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form action="book.php" method="POST" id="bookingForm">
                    <?= csrf_field() ?>

                    <h3 class="form-section-title">1. Stay Dates & Room Selection</h3>

                    <div class="grid-2col">
                        <div class="form-group">
                            <label for="check_in">Check-In Date *</label>
                            <input 
                                type="date" 
                                id="check_in" 
                                name="check_in" 
                                class="form-input" 
                                required 
                                min="<?= date('Y-m-d') ?>" 
                                value="<?= e($_POST['check_in'] ?? $checkInDate) ?>"
                            >
                        </div>
                        <div class="form-group">
                            <label for="check_out">Check-Out Date *</label>
                            <input 
                                type="date" 
                                id="check_out" 
                                name="check_out" 
                                class="form-input" 
                                required 
                                min="<?= date('Y-m-d', strtotime('+1 day')) ?>" 
                                value="<?= e($_POST['check_out'] ?? $checkOutDate) ?>"
                            >
                        </div>
                    </div>

                    <div class="grid-2col">
                        <div class="form-group">
                            <label for="room_type_id">Room Category *</label>
                            <select id="room_type_id" name="room_type_id" class="form-select" required>
                                <option value="">-- Choose a Room Category --</option>
                                <?php foreach ($allRoomTypes as $rt): ?>
                                    <?php 
                                        $selected = ($preselectedRoomTypeId === (int)$rt['room_type_id'] || (int)($_POST['room_type_id'] ?? 0) === (int)$rt['room_type_id']) ? 'selected' : '';
                                        $hasUnits = (int)$rt['active_units'] > 0;
                                    ?>
                                    <option 
                                        value="<?= (int)$rt['room_type_id'] ?>" 
                                        data-price="<?= (float)$rt['price_per_night'] ?>"
                                        data-guests="<?= (int)$rt['max_guests'] ?>"
                                        data-image="<?= e($rt['primary_image'] ?? 'assets/images/1600/_DSC0293.jpg') ?>"
                                        data-units="<?= (int)$rt['active_units'] ?>"
                                        <?= !$hasUnits ? 'disabled' : '' ?>
                                        <?= $selected ?>
                                    >
                                        <?= e($rt['type_name']) ?> (<?= format_price($rt['price_per_night']) ?> / night) <?= !$hasUnits ? '— (No physical units configured yet)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="number_of_guests">Number of Guests *</label>
                            <select id="number_of_guests" name="number_of_guests" class="form-select" required>
                                <option value="1">1 Guest</option>
                                <option value="2" selected>2 Guests</option>
                                <option value="3">3 Guests</option>
                                <option value="4">4 Guests</option>
                            </select>
                        </div>
                    </div>

                    <h3 class="form-section-title" style="margin-top: 24px;">2. Guest Contact Information</h3>
                    <p style="font-size: 0.85rem; color: var(--muted); margin-bottom: 14px;">
                        No account registration required. Your confirmation reference will be sent to this email.
                    </p>

                    <div class="form-group">
                        <label for="guest_name">Full Name *</label>
                        <input 
                            type="text" 
                            id="guest_name" 
                            name="guest_name" 
                            class="form-input" 
                            required 
                            placeholder="e.g. Johnathan Doe" 
                            value="<?= e($_POST['guest_name'] ?? '') ?>"
                        >
                    </div>

                    <div class="grid-2col">
                        <div class="form-group">
                            <label for="guest_email">Email Address *</label>
                            <input 
                                type="email" 
                                id="guest_email" 
                                name="guest_email" 
                                class="form-input" 
                                required 
                                placeholder="name@example.com" 
                                value="<?= e($_POST['guest_email'] ?? '') ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="guest_phone">Phone / WhatsApp Number *</label>
                            <input 
                                type="tel" 
                                id="guest_phone" 
                                name="guest_phone" 
                                class="form-input" 
                                required 
                                placeholder="+255 7xx xxx xxx" 
                                value="<?= e($_POST['guest_phone'] ?? '') ?>"
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="special_requests">Special Requests (Optional)</label>
                        <textarea 
                            id="special_requests" 
                            name="special_requests" 
                            class="form-textarea" 
                            rows="3" 
                            placeholder="e.g. Late check-in after 20:00, quiet room, extra pillows..."
                        ><?= e($_POST['special_requests'] ?? '') ?></textarea>
                    </div>

                    <h3 class="form-section-title" style="margin-top: 24px;">3. Payment Preference</h3>

                    <label class="radio-option">
                        <input type="radio" name="payment_choice" value="pay_at_hotel" checked>
                        <div>
                            <strong>Pay at the Hotel Front Desk</strong>
                            <div style="font-size: 0.82rem; color: var(--muted);">Pay upon arrival at reception with Cash, Card, or Mobile Money.</div>
                        </div>
                    </label>

                    <?php 
                        $activeElectronicMethods = array_filter($paymentMethods, function($m) {
                            return in_array($m['method_type'], ['mobile_money', 'bank_transfer'], true);
                        });
                    ?>
                    <label class="radio-option">
                        <input type="radio" name="payment_choice" value="manual_transfer">
                        <div>
                            <strong>Mobile Money / Bank Transfer</strong>
                            <div style="font-size: 0.82rem; color: var(--muted);">
                                <?php if (!empty($activeElectronicMethods)): ?>
                                    Accepted channels: <strong><?= implode(', ', array_map(function($m){ return e($m['method_name']); }, $activeElectronicMethods)) ?></strong>. Details displayed on confirmation.
                                <?php else: ?>
                                    Advance electronic transfer details can be arranged with hotel reception upon booking.
                                <?php endif; ?>
                            </div>
                        </div>
                    </label>

                    <button type="submit" class="btn-submit-booking" data-loading-text="Confirming Reservation...">
                        Confirm Reservation &rarr;
                    </button>
                </form>
            </div>

            <!-- Real-Time Reservation Summary -->
            <div>
                <div class="summary-card" data-animation="animate--fade-up">
                    <h3 class="summary-title">Reservation Summary</h3>

                    <div id="summaryPreview" style="margin-bottom: 16px;">
                        <img 
                            id="summaryRoomImg" 
                            src="assets/images/1600/_DSC0293.jpg" 
                            alt="Room Thumbnail" 
                            style="width: 100%; height: 160px; object-fit: cover; border-radius: 8px; margin-bottom: 12px;"
                        >
                        <h4 id="summaryRoomName" style="color: var(--primary); font-size: 1.1rem; margin-bottom: 4px;">Select a room</h4>
                        <div id="summaryRoomPrice" style="font-size: 0.9rem; color: var(--muted);">Select dates to calculate stay</div>
                    </div>

                    <div class="summary-row">
                        <span>Check-In:</span>
                        <strong id="summaryCheckIn">—</strong>
                    </div>

                    <div class="summary-row">
                        <span>Check-Out:</span>
                        <strong id="summaryCheckOut">—</strong>
                    </div>

                    <div class="summary-row">
                        <span>Total Nights:</span>
                        <strong id="summaryNights">1 night</strong>
                    </div>

                    <div class="summary-row summary-total">
                        <span>Estimated Total:</span>
                        <span id="summaryTotalAmount" style="color: var(--primary);">TZS 0</span>
                    </div>

                    <div style="margin-top: 20px; padding-top: 14px; border-top: 1px solid rgba(0,0,0,0.08); font-size: 0.82rem; color: var(--muted); line-height: 1.4;">
                        <p style="margin-bottom: 6px;">&bull; <strong>Check-In:</strong> 14:00 onwards</p>
                        <p style="margin-bottom: 6px;">&bull; <strong>Check-Out:</strong> 11:00</p>
                        <p>&bull; Complimentary breakfast & high-speed Wi-Fi included.</p>
                    </div>
                </div>
            </div>

        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const checkInInput = document.getElementById('check_in');
    const checkOutInput = document.getElementById('check_out');
    const roomSelect = document.getElementById('room_type_id');

    const summaryRoomImg = document.getElementById('summaryRoomImg');
    const summaryRoomName = document.getElementById('summaryRoomName');
    const summaryRoomPrice = document.getElementById('summaryRoomPrice');
    const summaryCheckIn = document.getElementById('summaryCheckIn');
    const summaryCheckOut = document.getElementById('summaryCheckOut');
    const summaryNights = document.getElementById('summaryNights');
    const summaryTotalAmount = document.getElementById('summaryTotalAmount');

    function updateSummary() {
        const inDate = new Date(checkInInput.value);
        const outDate = new Date(checkOutInput.value);
        const selectedOpt = roomSelect.options[roomSelect.selectedIndex];

        summaryCheckIn.textContent = checkInInput.value || '—';
        summaryCheckOut.textContent = checkOutInput.value || '—';

        let nights = 1;
        if (inDate && outDate && outDate > inDate) {
            const diffTime = Math.abs(outDate - inDate);
            nights = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
        }
        summaryNights.textContent = nights + (nights === 1 ? ' night' : ' nights');

        if (selectedOpt && selectedOpt.value) {
            const price = parseFloat(selectedOpt.dataset.price) || 0;
            const img = selectedOpt.dataset.image || 'assets/images/1600/_DSC0293.jpg';
            const name = selectedOpt.text.split('(')[0].trim();

            summaryRoomName.textContent = name;
            summaryRoomPrice.textContent = 'TZS ' + price.toLocaleString() + ' / night';
            summaryRoomImg.src = img;

            const total = price * nights;
            summaryTotalAmount.textContent = 'TZS ' + total.toLocaleString();
        } else {
            summaryRoomName.textContent = 'Please choose a room';
            summaryRoomPrice.textContent = 'Select category above';
            summaryTotalAmount.textContent = 'TZS 0';
        }
    }

    checkInInput.addEventListener('change', () => {
        // Enforce checkOut min date
        const nextDay = new Date(checkInInput.value);
        nextDay.setDate(nextDay.getDate() + 1);
        checkOutInput.min = nextDay.toISOString().split('T')[0];
        if (new Date(checkOutInput.value) <= new Date(checkInInput.value)) {
            checkOutInput.value = checkOutInput.min;
        }
        updateSummary();
    });

    checkOutInput.addEventListener('change', updateSummary);
    roomSelect.addEventListener('change', updateSummary);

    // Initial update
    updateSummary();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
