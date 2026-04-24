<?php
/**
 * MESSAGES PAGE WITH WHATSAPP INTEGRATION
 * Complete real-time messaging system for homeowners with WhatsApp option
 */

ob_start();

function url($path = '') {
    $base_url = '/handyman_platform';
    $path = ltrim($path, '/');
    return $base_url . '/' . $path;
}

define('PAGE_TITLE', 'Messages');

require_once __DIR__ . '/../../includes/config/constants.php';
require_once __DIR__ . '/../../includes/config/database.php';
require_once __DIR__ . '/../../includes/config/session.php';
require_once __DIR__ . '/../../includes/functions/profile_functions.php';
require_once __DIR__ . '/../../includes/functions/message_functions.php';
require_once __DIR__ . '/../../includes/functions/upload_functions.php';
require_once __DIR__ . '/../../includes/functions/avatar_functions.php';

requireLogin();
if (!isHomeowner()) {
    header('Location: ' . url('index.php'));
    exit();
}

$user_id = $_SESSION['user_id'];
$conversation_id = $_GET['conversation'] ?? null;
$handyman_id = $_GET['new'] ?? null;
$success_message = '';
$error_message = '';

// Helper function to generate clean avatar URL
function getMessageAvatarUrl($avatar, $first_name, $last_name, $size = 50) {
    if (!empty($avatar) && $avatar !== 'default-avatar.png' && $avatar !== 'null') {
        $file_path = dirname(__DIR__, 2) . '/uploads/profiles/' . $avatar;
        if (file_exists($file_path)) {
            return '/handyman_platform/uploads/profiles/' . $avatar . '?t=' . time();
        }
    }
    // Use ui-avatars.com for crisp, clear initials
    $name = urlencode($first_name . ' ' . $last_name);
    return "https://ui-avatars.com/api/?name={$name}&size={$size}&background=667eea&color=fff&bold=true&length=2";
}

// Handle new message to specific handyman
if ($handyman_id) {
    $conversation_id = getOrCreateConversation($user_id, $handyman_id);
    if ($conversation_id) {
        header('Location: ' . url('dashboard/homeowner/messages.php?conversation=' . $conversation_id));
        exit();
    }
}

// Get conversations
$conversations = getConversations($user_id);

// Get current conversation details
$current_conversation = null;
$other_user = null;
if ($conversation_id) {
    $current_conversation = getConversation($conversation_id, $user_id);
    if ($current_conversation) {
        markMessagesAsRead($conversation_id, $user_id);
    }
}

// Get unread count for header
$unread_count = getUnreadCount($user_id);

require_once __DIR__ . '/../../includes/components/header.php';
?>

<style>
:root {
    --primary: #667eea;
    --secondary: #764ba2;
    --success: #48bb78;
    --danger: #f56565;
    --warning: #ed8936;
    --info: #4299e1;
    --dark: #2d3748;
    --light: #f7fafc;
    --gray: #718096;
    --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --whatsapp: #25D366;
}

body {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
}

.messages-wrapper {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(10px);
    min-height: 100vh;
    border-radius: 40px 40px 0 0;
    margin-top: 20px;
    padding: 30px;
}

.page-header {
    background: var(--gradient);
    border-radius: 30px;
    padding: 30px;
    color: white;
    margin-bottom: 30px;
}

.page-title {
    font-size: 2.2rem;
    font-weight: 700;
    margin-bottom: 10px;
}

.messages-container {
    background: white;
    border-radius: 30px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    min-height: 600px;
    display: flex;
}

.conversations-sidebar {
    width: 350px;
    border-right: 1px solid #e2e8f0;
    background: #fafbfc;
    display: flex;
    flex-direction: column;
}

.conversations-header {
    padding: 20px;
    border-bottom: 1px solid #e2e8f0;
    background: white;
}

.conversations-header h5 {
    font-weight: 700;
    color: #2d3748;
    margin: 0;
}

.conversations-list {
    flex: 1;
    overflow-y: auto;
    max-height: 600px;
}

.conversation-item {
    display: flex;
    align-items: center;
    padding: 15px 20px;
    cursor: pointer;
    transition: all 0.3s;
    border-bottom: 1px solid #e2e8f0;
    position: relative;
    text-decoration: none;
}

.conversation-item:hover {
    background: rgba(102,126,234,0.05);
}

.conversation-item.active {
    background: rgba(102,126,234,0.1);
    border-left: 3px solid #667eea;
}

.conversation-avatar {
    width: 50px;
    height: 50px;
    border-radius: 15px;
    object-fit: cover;
    margin-right: 15px;
    background: var(--primary);
}

/* Style for ui-avatars */
.conversation-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.conversation-info {
    flex: 1;
    min-width: 0;
}

.conversation-name {
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 3px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.conversation-last-message {
    font-size: 0.85rem;
    color: #718096;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.conversation-time {
    font-size: 0.7rem;
    color: #a0aec0;
}

.unread-badge {
    background: #667eea;
    color: white;
    font-size: 0.7rem;
    padding: 2px 6px;
    border-radius: 10px;
    margin-left: 5px;
}

.chat-area {
    flex: 1;
    display: flex;
    flex-direction: column;
    background: white;
}

.chat-header {
    padding: 20px 30px;
    border-bottom: 1px solid #e2e8f0;
    background: white;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.chat-header-left {
    display: flex;
    align-items: center;
}

.chat-header-avatar {
    width: 50px;
    height: 50px;
    border-radius: 15px;
    object-fit: cover;
    margin-right: 15px;
    background: var(--primary);
}

.chat-header-avatar[src*="ui-avatars.com"] {
    object-fit: contain;
}

.chat-header-info h5 {
    font-weight: 700;
    margin: 0;
    color: #2d3748;
}

.chat-header-info p {
    margin: 0;
    font-size: 0.85rem;
    color: #718096;
}

.chat-header-actions {
    display: flex;
    gap: 10px;
}

.btn-whatsapp {
    background: var(--whatsapp);
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 25px;
    font-size: 0.9rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    transition: all 0.3s;
    text-decoration: none;
}

.btn-whatsapp:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(37, 211, 102, 0.3);
    color: white;
}

.chat-messages {
    flex: 1;
    overflow-y: auto;
    padding: 30px;
    background: #f8fafd;
    max-height: 500px;
}

.message {
    display: flex;
    margin-bottom: 20px;
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.message.sent {
    justify-content: flex-end;
}

.message-bubble {
    max-width: 70%;
    padding: 12px 18px;
    border-radius: 20px;
    position: relative;
}

.message.sent .message-bubble {
    background: var(--gradient);
    color: white;
    border-bottom-right-radius: 5px;
}

.message.received .message-bubble {
    background: white;
    color: #2d3748;
    border-bottom-left-radius: 5px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.message-time {
    font-size: 0.7rem;
    margin-top: 5px;
    opacity: 0.7;
}

.message.sent .message-time {
    text-align: right;
    color: rgba(255,255,255,0.7);
}

.message.received .message-time {
    color: #a0aec0;
}

.message-status {
    font-size: 0.7rem;
    margin-left: 5px;
}

.typing-indicator {
    display: flex;
    gap: 5px;
    padding: 10px 15px;
    background: white;
    border-radius: 20px;
    margin-bottom: 10px;
    width: fit-content;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.typing-indicator span {
    width: 8px;
    height: 8px;
    background: #667eea;
    border-radius: 50%;
    animation: typing 1s infinite ease-in-out;
}

.typing-indicator span:nth-child(2) { animation-delay: 0.2s; }
.typing-indicator span:nth-child(3) { animation-delay: 0.4s; }

@keyframes typing {
    0%, 60%, 100% { transform: translateY(0); }
    30% { transform: translateY(-10px); }
}

.chat-input-area {
    padding: 20px 30px;
    border-top: 1px solid #e2e8f0;
    background: white;
}

.chat-form {
    display: flex;
    gap: 10px;
    align-items: flex-end;
}

.chat-input {
    flex: 1;
    border: 2px solid #e2e8f0;
    border-radius: 25px;
    padding: 12px 20px;
    font-size: 0.95rem;
    transition: all 0.3s;
    resize: none;
    min-height: 50px;
    max-height: 150px;
    font-family: inherit;
}

.chat-input:focus {
    border-color: #667eea;
    outline: none;
    box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
}

.chat-send-btn {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: var(--gradient);
    color: white;
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s;
}

.chat-send-btn:hover {
    transform: scale(1.1);
    box-shadow: 0 5px 15px rgba(102,126,234,0.3);
}

.chat-send-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    transform: none;
}

.attachment-btn {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: #a0aec0;
    color: white;
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s;
}

.attachment-btn:hover {
    background: #718096;
}

.attachment-preview {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 10px;
    padding: 10px;
    background: #f7fafc;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
}

.attachment-preview img {
    width: 50px;
    height: 50px;
    border-radius: 8px;
    object-fit: cover;
}

.attachment-preview .file-info {
    flex: 1;
}

.attachment-preview .file-name {
    font-weight: 600;
    font-size: 0.9rem;
    color: #2d3748;
}

.attachment-preview .file-size {
    font-size: 0.8rem;
    color: #718096;
}

.attachment-remove {
    background: none;
    border: none;
    color: #f56565;
    cursor: pointer;
    padding: 5px 10px;
    font-size: 1.2rem;
}

.attachment-remove:hover {
    color: #c53030;
}

.message-attachment {
    margin-top: 10px;
    padding: 8px 12px;
    background: rgba(255,255,255,0.1);
    border-radius: 8px;
    display: inline-block;
}

.message-attachment a {
    color: inherit;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 8px;
}

.message-attachment i {
    font-size: 1.2rem;
}

.empty-chat {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    height: 100%;
    padding: 40px;
    text-align: center;
}

.empty-chat i {
    font-size: 4rem;
    color: #cbd5e0;
    margin-bottom: 20px;
}

.empty-chat h4 {
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 10px;
}

.empty-chat p {
    color: #718096;
    max-width: 300px;
}

.whatsapp-chat-btn {
    background: var(--whatsapp);
    color: white;
    border: none;
    padding: 12px 24px;
    border-radius: 30px;
    font-size: 1rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    transition: all 0.3s;
    text-decoration: none;
    margin-top: 20px;
}

.whatsapp-chat-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(37, 211, 102, 0.3);
    color: white;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .messages-container {
        flex-direction: column;
    }
    
    .conversations-sidebar {
        width: 100%;
        border-right: none;
        border-bottom: 1px solid #e2e8f0;
    }
    
    .conversations-list {
        max-height: 200px;
    }
    
    .chat-area {
        height: 500px;
    }
    
    .chat-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
    
    .chat-header-actions {
        width: 100%;
        justify-content: flex-end;
    }
}

/* Scrollbar Styling */
::-webkit-scrollbar {
    width: 6px;
}

::-webkit-scrollbar-track {
    background: #f1f1f1;
}

::-webkit-scrollbar-thumb {
    background: #cbd5e0;
    border-radius: 3px;
}

::-webkit-scrollbar-thumb:hover {
    background: #a0aec0;
}
</style>

<div class="messages-wrapper">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="page-title">
                    <i class="fas fa-comments me-3"></i>
                    Messages
                    <?php if ($unread_count > 0): ?>
                        <span class="badge bg-danger ms-2"><?php echo $unread_count; ?> unread</span>
                    <?php endif; ?>
                </h1>
                <p class="lead mb-0">
                    Chat with handymen in real-time or switch to WhatsApp
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <a href="<?php echo url('public/search.php'); ?>" class="btn btn-light btn-lg rounded-pill px-4">
                    <i class="fas fa-user-plus me-2"></i>New Conversation
                </a>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo htmlspecialchars($error_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Messages Container -->
    <div class="messages-container">
        <!-- Conversations Sidebar -->
        <div class="conversations-sidebar">
            <div class="conversations-header">
                <h5>Conversations</h5>
            </div>
            
            <div class="conversations-list" id="conversationsList">
                <?php if (empty($conversations)): ?>
                    <div class="text-center p-4">
                        <p class="text-muted">No conversations yet</p>
                        <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary btn-sm">
                            Find Handymen
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($conversations as $conv): ?>
                        <a href="?conversation=<?php echo $conv['id']; ?>" 
                           class="conversation-item <?php echo $conversation_id == $conv['id'] ? 'active' : ''; ?>"
                           data-conversation-id="<?php echo $conv['id']; ?>">
                            <img src="<?php echo getMessageAvatarUrl($conv['avatar'] ?? null, $conv['first_name'] ?? '', $conv['last_name'] ?? '', 50); ?>" 
                                 alt="" class="conversation-avatar">
                            <div class="conversation-info">
                                <div class="conversation-name">
                                    <span><?php echo htmlspecialchars($conv['first_name'] . ' ' . $conv['last_name']); ?></span>
                                    <?php if ($conv['unread_count'] > 0): ?>
                                        <span class="unread-badge"><?php echo $conv['unread_count']; ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($conv['business_name'])): ?>
                                    <small class="text-primary d-block"><?php echo htmlspecialchars($conv['business_name']); ?></small>
                                <?php endif; ?>
                                <div class="conversation-last-message">
                                    <?php 
                                    if ($conv['last_message']) {
                                        echo htmlspecialchars(substr($conv['last_message'], 0, 40));
                                        if (strlen($conv['last_message']) > 40) echo '...';
                                    } else {
                                        echo 'No messages yet';
                                    }
                                    ?>
                                </div>
                                <div class="conversation-time">
                                    <?php echo $conv['last_message_time'] ? getTimeAgo($conv['last_message_time']) : ''; ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Chat Area -->
        <div class="chat-area">
            <?php if ($conversation_id && $current_conversation): ?>
                <!-- Chat Header with WhatsApp Option -->
                <div class="chat-header">
                    <div class="chat-header-left">
                        <img src="<?php echo getMessageAvatarUrl($current_conversation['avatar'] ?? null, $current_conversation['first_name'] ?? '', $current_conversation['last_name'] ?? '', 50); ?>" 
                             alt="" class="chat-header-avatar">
                        <div class="chat-header-info">
                            <h5><?php echo htmlspecialchars($current_conversation['first_name'] . ' ' . $current_conversation['last_name']); ?></h5>
                            <?php if ($current_conversation['user_type'] === 'handyman'): ?>
                                <p>
                                    <?php if (!empty($current_conversation['business_name'])): ?>
                                        <?php echo htmlspecialchars($current_conversation['business_name']); ?> •
                                    <?php endif; ?>
                                    <?php if (!empty($current_conversation['hourly_rate'])): ?>
                                        KES <?php echo number_format($current_conversation['hourly_rate'], 2); ?>/hr
                                    <?php endif; ?>
                                    <?php if (!empty($current_conversation['rating_avg'])): ?>
                                        • ⭐ <?php echo number_format($current_conversation['rating_avg'], 1); ?>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if (!empty($current_conversation['phone'])): ?>
                        <div class="chat-header-actions">
                            <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $current_conversation['phone']); ?>?text=<?php echo urlencode("Hello, I'm interested in your services."); ?>" 
                               target="_blank" 
                               class="btn-whatsapp">
                                <i class="fab fa-whatsapp"></i>
                                WhatsApp
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Messages -->
                <div class="chat-messages" id="chatMessages" data-conversation="<?php echo $conversation_id; ?>" data-user="<?php echo $user_id; ?>">
                    <!-- Messages will be loaded here via AJAX -->
                    <div class="text-center p-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>

                <!-- Typing Indicator -->
                <div id="typingIndicator" class="typing-indicator" style="display: none; margin: 10px 30px;">
                    <span></span>
                    <span></span>
                    <span></span>
                    <span class="ms-2 small">typing...</span>
                </div>

                <!-- Input Area -->
                <div class="chat-input-area">
                    <form id="messageForm" enctype="multipart/form-data">
                        <input type="hidden" name="conversation_id" value="<?php echo $conversation_id; ?>">
                        
                        <div class="chat-form">
                            <button type="button" class="attachment-btn" id="attachmentBtn">
                                <i class="fas fa-paperclip"></i>
                            </button>
                            <input type="file" id="fileInput" name="attachment" style="display: none;" accept="image/*,.pdf,.doc,.docx,.txt">
                            
                            <textarea class="chat-input" id="messageInput" 
                                      placeholder="Type your message..." 
                                      rows="1"></textarea>
                            
                            <button type="submit" class="chat-send-btn" id="sendBtn">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                        
                        <div id="attachmentPreview" class="attachment-preview" style="display: none;">
                            <img src="" alt="Preview" id="previewImage">
                            <div class="file-info">
                                <span class="file-name" id="fileName"></span>
                                <span class="file-size" id="fileSize"></span>
                            </div>
                            <button type="button" class="attachment-remove" onclick="removeAttachment()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </form>
                </div>

            <?php else: ?>
                <!-- Empty State with WhatsApp Option -->
                <div class="empty-chat">
                    <i class="fas fa-comments"></i>
                    <h4>Select a conversation</h4>
                    <p>Choose a conversation from the list to start chatting</p>
                    <?php if (empty($conversations)): ?>
                        <a href="<?php echo url('public/search.php'); ?>" class="btn btn-primary mt-3">
                            Find Handymen
                        </a>
                        <div class="mt-4">
                            <small class="text-muted">or</small>
                        </div>
                        <a href="#" class="whatsapp-chat-btn" onclick="alert('Save handyman\'s phone number to start WhatsApp chat'); return false;">
                            <i class="fab fa-whatsapp fa-lg"></i>
                            Start WhatsApp Chat
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    const conversationId = <?php echo $conversation_id ?: 'null'; ?>;
    const userId = <?php echo $user_id; ?>;
    let lastMessageId = 0;
    let typingTimeout = null;
    let isTyping = false;
    
    if (!conversationId) return;
    
    // Load messages
    function loadMessages() {
        $.ajax({
            url: '<?php echo url("dashboard/homeowner/ajax/get_messages.php"); ?>',
            data: {
                conversation_id: conversationId,
                last_message_id: lastMessageId
            },
            dataType: 'json',
            success: function(response) {
                if (response.success && response.messages.length > 0) {
                    appendMessages(response.messages);
                    
                    // Update last message ID
                    const lastMsg = response.messages[response.messages.length - 1];
                    if (lastMsg.id > lastMessageId) {
                        lastMessageId = lastMsg.id;
                    }
                }
                
                // Update typing indicator
                if (response.typing && response.typing.length > 0) {
                    $('#typingIndicator').show();
                } else {
                    $('#typingIndicator').hide();
                }
            }
        });
    }
    
    // Append messages to chat
    function appendMessages(messages) {
        const chatMessages = $('#chatMessages');
        let shouldScroll = false;
        
        // Check if we should auto-scroll
        const isScrolledToBottom = chatMessages[0].scrollHeight - chatMessages[0].scrollTop <= chatMessages[0].clientHeight + 100;
        
        messages.forEach(function(msg) {
            const isSent = msg.sender_id == userId;
            const messageClass = isSent ? 'sent' : 'received';
            
            // Check if message already exists
            if ($(`#msg-${msg.id}`).length > 0) return;
            
            let statusHtml = '';
            if (isSent) {
                if (msg.is_read) {
                    statusHtml = '<span class="message-status" title="Read"><i class="fas fa-check-double"></i></span>';
                } else {
                    statusHtml = '<span class="message-status" title="Sent"><i class="fas fa-check"></i></span>';
                }
            }
            
            let attachmentHtml = '';
            if (msg.attachment) {
                const isImage = msg.attachment.match(/\.(jpg|jpeg|png|gif)$/i);
                if (isImage) {
                    attachmentHtml = `
                        <div class="message-attachment">
                            <a href="<?php echo url('uploads/messages/'); ?>${msg.attachment}" target="_blank">
                                <i class="fas fa-image"></i>
                                View Image
                            </a>
                        </div>
                    `;
                } else {
                    attachmentHtml = `
                        <div class="message-attachment">
                            <a href="<?php echo url('uploads/messages/'); ?>${msg.attachment}" target="_blank">
                                <i class="fas fa-file"></i>
                                View Attachment
                            </a>
                        </div>
                    `;
                }
            }
            
            const messageHtml = `
                <div class="message ${messageClass}" id="msg-${msg.id}">
                    <div class="message-bubble">
                        ${nl2br(escapeHtml(msg.content))}
                        ${attachmentHtml}
                        <div class="message-time">
                            ${formatTime(msg.created_at)}
                            ${statusHtml}
                        </div>
                    </div>
                </div>
            `;
            
            chatMessages.append(messageHtml);
            
            if (isScrolledToBottom) {
                shouldScroll = true;
            }
        });
        
        if (shouldScroll) {
            chatMessages.scrollTop(chatMessages[0].scrollHeight);
        }
    }
    
    // Send message
    $('#messageForm').submit(function(e) {
        e.preventDefault();
        
        const message = $('#messageInput').val().trim();
        const fileInput = $('#fileInput')[0];
        
        if (!message && (!fileInput.files || fileInput.files.length === 0)) {
            alert('Please enter a message or attach a file');
            return;
        }
        
        const formData = new FormData();
        formData.append('conversation_id', conversationId);
        formData.append('message', message);
        
        if (fileInput.files.length > 0) {
            formData.append('attachment', fileInput.files[0]);
        }
        
        const sendBtn = $('#sendBtn');
        sendBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
        
        $.ajax({
            url: '<?php echo url("dashboard/homeowner/ajax/send_message.php"); ?>',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#messageInput').val('').trigger('input');
                    removeAttachment();
                    loadMessages(); // Immediate load to show sent message
                } else {
                    alert(response.message);
                }
            },
            error: function() {
                alert('Failed to send message');
            },
            complete: function() {
                sendBtn.prop('disabled', false).html('<i class="fas fa-paper-plane"></i>');
            }
        });
    });
    
    // Typing indicator
    $('#messageInput').on('input', function() {
        if (!isTyping) {
            isTyping = true;
            $.ajax({
                url: '<?php echo url("dashboard/homeowner/ajax/typing.php"); ?>',
                type: 'POST',
                data: {
                    conversation_id: conversationId,
                    typing: 1
                }
            });
        }
        
        clearTimeout(typingTimeout);
        typingTimeout = setTimeout(function() {
            isTyping = false;
            $.ajax({
                url: '<?php echo url("dashboard/homeowner/ajax/typing.php"); ?>',
                type: 'POST',
                data: {
                    conversation_id: conversationId,
                    typing: 0
                }
            });
        }, 3000);
        
        // Auto-resize
        this.style.height = 'auto';
        this.style.height = (this.scrollHeight) + 'px';
    });
    
    // File attachment
    $('#attachmentBtn').click(function() {
        $('#fileInput').click();
    });
    
    $('#fileInput').change(function(e) {
        const file = e.target.files[0];
        if (file) {
            $('#fileName').text(file.name);
            $('#fileSize').text((file.size / 1024).toFixed(1) + ' KB');
            
            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    $('#previewImage').attr('src', e.target.result).show();
                };
                reader.readAsDataURL(file);
            } else {
                $('#previewImage').hide();
            }
            
            $('#attachmentPreview').show();
        }
    });
    
    // Load messages periodically
    loadMessages(); // Initial load
    setInterval(loadMessages, 3000); // Poll every 3 seconds
    
    // Helper functions
    function nl2br(str) {
        return str.replace(/\n/g, '<br>');
    }
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    function formatTime(timestamp) {
        const date = new Date(timestamp);
        return date.toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    }
});

function removeAttachment() {
    $('#fileInput').val('');
    $('#attachmentPreview').hide();
}
</script>

<?php
require_once __DIR__ . '/../../includes/components/footer.php';
ob_end_flush();
?>