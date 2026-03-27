<?php
require_once 'config.php';
require_once 'includes/background-music.php';

// Redirect if not logged in
if (!isLoggedIn()) {
    header('Location: login.php');
    exit();
}

$success = '';
$error = '';

// Handle new prayer request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_prayer'])) {
    $title = sanitizeInput($_POST['title']);
    $request = sanitizeInput($_POST['request']);
    $is_anonymous = isset($_POST['anonymous']) ? 1 : 0;
    $user_id = getCurrentUserID();
    
    if (empty($title) || empty($request)) {
        $error = 'Title and prayer request are required.';
    } else {
        $conn = getDBConnection();
        $sql = "INSERT INTO prayer_requests (user_id, title, request, is_anonymous) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("issi", $user_id, $title, $request, $is_anonymous);
        
        if ($stmt->execute()) {
            $success = 'Prayer request shared successfully!';
            $_POST = [];
        } else {
            $error = 'Error sharing prayer request. Please try again.';
        }
        
        $conn->close();
    }
}

// Handle prayer support
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['support_prayer'])) {
    $prayer_id = intval($_POST['prayer_id']);
    $user_id = getCurrentUserID();
    
    $conn = getDBConnection();
    
    // Check if already supported
    $check_sql = "SELECT id FROM prayer_support WHERE prayer_request_id = ? AND user_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("ii", $prayer_id, $user_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Remove support
        $delete_sql = "DELETE FROM prayer_support WHERE prayer_request_id = ? AND user_id = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("ii", $prayer_id, $user_id);
        $delete_stmt->execute();
    } else {
        // Add support
        $insert_sql = "INSERT INTO prayer_support (prayer_request_id, user_id) VALUES (?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("ii", $prayer_id, $user_id);
        $insert_stmt->execute();
    }
    
    $conn->close();
    
    // Update prayer count
    $conn = getDBConnection();
    $update_sql = "UPDATE prayer_requests SET prayer_count = (SELECT COUNT(*) FROM prayer_support WHERE prayer_request_id = ?) WHERE id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("ii", $prayer_id, $prayer_id);
    $update_stmt->execute();
    $conn->close();
    
    header("Location: prayer-circle.php#prayer-$prayer_id");
    exit();
}

// Get prayer requests
function getPrayerRequests() {
    $conn = getDBConnection();
    $current_user_id = getCurrentUserID();
    
    $sql = "
        SELECT pr.*, u.username, u.full_name,
               (SELECT COUNT(*) FROM prayer_support WHERE prayer_request_id = pr.id) as support_count,
               (SELECT COUNT(*) FROM prayer_support WHERE prayer_request_id = pr.id AND user_id = ?) as user_supported
        FROM prayer_requests pr
        LEFT JOIN users u ON pr.user_id = u.id
        ORDER BY pr.created_at DESC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $current_user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $prayers = $result->fetch_all(MYSQLI_ASSOC);
    $conn->close();
    
    return $prayers;
}

$prayers = getPrayerRequests();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prayer Circle - TeensUp Faith</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header>
        <nav>
            <a href="index.php" class="logo">TeensUp Faith</a>
            <ul class="nav-links">
                <li><a href="index.php">Home</a></li>
                <li><a href="bible-topics.php">Bible Topics</a></li>
                <li><a href="testimonies.php">Testimonies</a></li>
                <li><a href="prayer-circle.php" class="active">Prayer Circle</a></li>
                <li><a href="worship.php">Bible Time</a></li>
                <li><a href="profile.php">Profile</a></li>
            </ul>
            <div class="user-menu">
                <a href="profile.php" class="user-avatar">
                    <?php echo strtoupper(substr($_SESSION['username'], 0, 2)); ?>
                </a>
            </div>
        </nav>
    </header>

    <main class="container">
        <!-- Page Header -->
        <div class="card" style="background: linear-gradient(135deg, #667eea, #764ba2); color: white; text-align: center;">
            <h1 style="font-size: 2rem; margin-bottom: 0.5rem;">🙏 Prayer Circle</h1>
            <p style="font-size: 1.1rem;">A safe space to share prayer requests and support one another in faith</p>
        </div>

        <!-- Daily Prayer Reminder -->
        <div class="card" style="background: var(--light-gold); text-align: center;">
            <h3 style="color: var(--primary-color); margin-bottom: 1rem;">Today's Prayer Focus</h3>
            <div class="bible-verse" style="margin: 0;">
                "Do not be anxious about anything, but in every situation, by prayer and petition, with thanksgiving, present your requests to God."
                <br><br>
                <strong>— Philippians 4:6</strong>
            </div>
        </div>

        <!-- Create Prayer Request -->
        <div class="card">
            <h2 style="color: var(--primary-color); margin-bottom: 1rem;">Share a Prayer Request</h2>
            
            <?php if ($error): ?>
                <div style="background: #FEE2E2; color: #DC2626; padding: 1rem; border-radius: 8px; margin-bottom: 1rem;">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div style="background: #D1FAE5; color: #059669; padding: 1rem; border-radius: 8px; margin-bottom: 1rem;">
                    <?php echo $success; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <input type="hidden" name="create_prayer" value="1">
                
                <div class="form-group">
                    <label for="title">Prayer Title *</label>
                    <input type="text" id="title" name="title" class="form-control" required 
                           placeholder="e.g., Prayer for exams, Family health, Guidance"
                           value="<?php echo isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''; ?>">
                </div>
                
                <div class="form-group">
                    <label for="request">Prayer Request *</label>
                    <textarea id="request" name="request" class="form-control" required rows="6" 
                              placeholder="Share what's on your heart... Be specific so others can pray effectively for you."><?php echo isset($_POST['request']) ? htmlspecialchars($_POST['request']) : ''; ?></textarea>
                </div>
                
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                        <input type="checkbox" id="anonymous" name="anonymous" style="width: auto;"
                               <?php echo isset($_POST['anonymous']) ? 'checked' : ''; ?>>
                        <span>Share anonymously (others won't see your name)</span>
                    </label>
                </div>
                
                <button type="submit" class="btn btn-primary" style="width: 100%;">
                    🙏 Share Prayer Request
                </button>
            </form>
        </div>

        <!-- Prayer Requests Feed -->
        <div class="prayer-feed">
            <h2 style="color: var(--primary-color); margin-bottom: 1.5rem;">Prayer Requests</h2>
            
            <?php if (empty($prayers)): ?>
                <div class="card" style="text-align: center; padding: 3rem;">
                    <h3 style="color: var(--text-light); margin-bottom: 1rem;">No prayer requests yet</h3>
                    <p style="color: var(--text-light);">Be the first to share a prayer request!</p>
                </div>
            <?php else: ?>
                <?php foreach ($prayers as $prayer): ?>
                    <article class="post fade-in" id="prayer-<?php echo $prayer['id']; ?>">
                        <div class="post-content">
                            <div class="prayer-request <?php echo $prayer['is_anonymous'] ? 'anonymous' : ''; ?>">
                                <h3><?php echo htmlspecialchars($prayer['title']); ?></h3>
                                <p style="margin: 1rem 0; line-height: 1.6;"><?php echo nl2br(htmlspecialchars($prayer['request'])); ?></p>
                                
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem;">
                                    <div style="display: flex; align-items: center; gap: 1rem;">
                                        <span class="prayer-count">🙏 <?php echo $prayer['support_count']; ?> prayers</span>
                                        <span style="color: var(--text-light); font-size: 0.875rem;">
                                            <?php echo timeAgo($prayer['created_at']); ?>
                                        </span>
                                    </div>
                                    
                                    <div>
                                        <?php if ($prayer['is_anonymous']): ?>
                                            <span style="color: var(--text-light); font-style: italic;">Anonymous Request</span>
                                        <?php else: ?>
                                            <span style="color: var(--text-light);">From <?php echo htmlspecialchars($prayer['full_name']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="post-actions">
                            <form method="POST" action="" style="display: inline;">
                                <input type="hidden" name="support_prayer" value="1">
                                <input type="hidden" name="prayer_id" value="<?php echo $prayer['id']; ?>">
                                <button type="submit" class="btn <?php echo $prayer['user_supported'] ? 'btn-secondary' : 'btn-accent'; ?> btn-sm">
                                    <?php echo $prayer['user_supported'] ? '✓ Prayed' : '🙏 Pray for them'; ?>
                                </button>
                            </form>
                            
                            <button class="btn btn-outline btn-sm" onclick="showPrayerGuide()">
                                📖 How to Pray
                            </button>
                            
                            <button class="btn btn-outline btn-sm" onclick="sendEncouragement(<?php echo $prayer['id']; ?>)">
                                💬 Send Encouragement
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Prayer Guide Modal -->
        <div id="prayerGuideModal" class="modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center;">
            <div class="card" style="max-width: 500px; margin: 2rem;">
                <h3 style="color: var(--primary-color); margin-bottom: 1rem;">How to Pray Effectively</h3>
                
                <div style="margin-bottom: 1.5rem;">
                    <h4 style="color: var(--primary-color); margin-bottom: 0.5rem;">🙏 The ACTS Method</h4>
                    <ul style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 0.5rem;"><strong>A</strong>doration - Praise God for who He is</li>
                        <li style="margin-bottom: 0.5rem;"><strong>C</strong>onfession - Ask for forgiveness</li>
                        <li style="margin-bottom: 0.5rem;"><strong>T</strong>hanksgiving - Thank God for His blessings</li>
                        <li style="margin-bottom: 0.5rem;"><strong>S</strong>upplication - Present your requests</li>
                    </ul>
                </div>
                
                <div style="margin-bottom: 1.5rem;">
                    <h4 style="color: var(--primary-color); margin-bottom: 0.5rem;">💡 Prayer Tips</h4>
                    <ul style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 0.5rem;">• Be specific in your prayers</li>
                        <li style="margin-bottom: 0.5rem;">• Pray with faith and expectation</li>
                        <li style="margin-bottom: 0.5rem;">• Listen for God's guidance</li>
                        <li style="margin-bottom: 0.5rem;">• Pray consistently</li>
                    </ul>
                </div>
                
                <div style="text-align: center;">
                    <button class="btn btn-primary" onclick="closePrayerGuide()">Close</button>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Show prayer guide modal
        function showPrayerGuide() {
            document.getElementById('prayerGuideModal').style.display = 'flex';
        }
        
        // Close prayer guide modal
        function closePrayerGuide() {
            document.getElementById('prayerGuideModal').style.display = 'none';
        }
        
        // Send encouragement (placeholder function)
        function sendEncouragement(prayerId) {
            const message = prompt("Send an encouraging message:");
            if (message) {
                // Here you would typically send this to the server
                alert('Thank you for your encouragement! Your message has been sent.');
            }
        }
        
        // Close modal when clicking outside
        document.getElementById('prayerGuideModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closePrayerGuide();
            }
        });
        
        // Auto-focus on title field
        document.getElementById('title').focus();
        
        // Add smooth scroll behavior
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        });
    </script>
</body>
</html>
