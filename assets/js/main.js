// Global JavaScript interactions for Buruuj Technical School

document.addEventListener('DOMContentLoaded', function() {
    // Initialize live table search on all pages
    initLiveTableSearch();

    // 1. Dark Mode Toggle
    const darkToggle = document.getElementById('dark-mode-toggle');
    if (darkToggle) {
        // Check local storage or system preferences
        if (localStorage.getItem('dark-mode') === 'enabled') {
            document.body.classList.add('dark-mode');
            updateDarkToggleIcon(true);
        }

        darkToggle.addEventListener('click', function() {
            document.body.classList.toggle('dark-mode');
            const isDark = document.body.classList.contains('dark-mode');
            localStorage.setItem('dark-mode', isDark ? 'enabled' : 'disabled');
            updateDarkToggleIcon(isDark);
        });
    }

    function updateDarkToggleIcon(isDark) {
        if (darkToggle) {
            darkToggle.innerHTML = isDark ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
        }
    }

    // 2. Mobile Sidebar Toggle
    const menuToggle = document.getElementById('menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            sidebar.classList.toggle('show');
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(e) {
            if (sidebar.classList.contains('show') && !sidebar.contains(e.target) && e.target !== menuToggle) {
                sidebar.classList.remove('show');
            }
        });
    }

    // 3. User Dropdown Toggle
    const userMenu = document.getElementById('user-menu-trigger');
    const userDropdown = document.getElementById('user-dropdown');
    if (userMenu && userDropdown) {
        userMenu.addEventListener('click', function(e) {
            e.stopPropagation();
            userDropdown.classList.toggle('show');
            // Close notification dropdown if open
            const notifDropdown = document.getElementById('notification-dropdown');
            if (notifDropdown) notifDropdown.classList.remove('show');
        });
    }

    // 4. Notification Dropdown Toggle & Fetch
    const notifBtn = document.getElementById('notification-btn');
    const notifDropdown = document.getElementById('notification-dropdown');
    if (notifBtn && notifDropdown) {
        notifBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            notifDropdown.classList.toggle('show');
            // Close user dropdown if open
            if (userDropdown) userDropdown.classList.remove('show');
            
            // Mark all notifications as read when opening dropdown
            markNotificationsAsRead();
        });

        // Load notifications initially
        loadNotifications();
    }

    // Close dropdowns on clicking anywhere outside
    document.addEventListener('click', function() {
        if (userDropdown) userDropdown.classList.remove('show');
        if (notifDropdown) notifDropdown.classList.remove('show');
    });

    // 5. Global Search Handler
    const searchInput = document.getElementById('global-search');
    const searchResults = document.getElementById('search-results');
    if (searchInput && searchResults) {
        let debounceTimer;
        searchInput.addEventListener('input', function() {
            clearTimeout(debounceTimer);
            const query = searchInput.value.trim();
            
            if (query.length < 2) {
                searchResults.style.display = 'none';
                return;
            }

            debounceTimer = setTimeout(() => {
                fetch(`/buruujbus/api/search.php?q=${encodeURIComponent(query)}`)
                    .then(response => response.json())
                    .then(data => {
                        searchResults.innerHTML = '';
                        if (data.length === 0) {
                            searchResults.innerHTML = '<div class="search-result-item"><span class="result-title">No records found</span></div>';
                        } else {
                            data.forEach(item => {
                                const el = document.createElement('a');
                                el.href = item.url;
                                el.className = 'search-result-item';
                                el.innerHTML = `
                                    <span class="result-title">${item.title}</span>
                                    <span class="result-meta">${item.type} • ${item.subtitle}</span>
                                `;
                                searchResults.appendChild(el);
                            });
                        }
                        searchResults.style.display = 'block';
                    })
                    .catch(err => console.error('Search error:', err));
            }, 300);
        });

        // Close search results when clicking outside
        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                searchResults.style.display = 'none';
            }
        });
    }
});

/**
 * Fetch notifications count and items via AJAX
 */
function loadNotifications() {
    const list = document.getElementById('notification-list');
    const badge = document.getElementById('notification-badge');
    
    if (!list) return;

    fetch('/buruujbus/api/notifications.php')
        .then(res => res.json())
        .then(data => {
            const unreadCount = data.filter(n => !n.is_read).length;
            if (unreadCount > 0) {
                badge.innerText = unreadCount;
                badge.style.display = 'flex';
            } else {
                badge.style.display = 'none';
            }

            list.innerHTML = '';
            if (data.length === 0) {
                list.innerHTML = '<li style="padding: 1rem; text-align: center; color: var(--text-muted); font-size: 0.85rem;">No new notifications</li>';
            } else {
                data.forEach(notif => {
                    const li = document.createElement('li');
                    const isUnread = notif.is_read ? '' : 'unread';
                    li.innerHTML = `
                        <div class="dropdown-item-link ${isUnread}">
                            <strong style="font-weight:600; font-size:0.85rem;">${escapeHtml(notif.title)}</strong>
                            <span style="font-size:0.75rem; color: var(--text-muted); margin-top:0.2rem;">${escapeHtml(notif.message)}</span>
                            <span style="font-size:0.65rem; color: var(--text-muted); margin-top:0.2rem; align-self: flex-end;">${notif.created_at}</span>
                        </div>
                    `;
                    list.appendChild(li);
                });
            }
        })
        .catch(err => console.error('Failed to load notifications:', err));
}

/**
 * Mark notifications as read using API call
 */
function markNotificationsAsRead() {
    const badge = document.getElementById('notification-badge');
    fetch('/buruujbus/api/notifications.php?action=mark_read', { method: 'POST' })
        .then(res => res.json())
        .then(data => {
            if (data.success && badge) {
                badge.style.display = 'none';
            }
        })
        .catch(err => console.error('Failed to mark notifications read:', err));
}

/**
 * Live Table Search – filters <tbody> rows as the user types.
 * Usage: add data-live-search="tableId" to any <input> element.
 */
function initLiveTableSearch() {
    document.querySelectorAll('[data-live-search]').forEach(function(input) {
        const tableId  = input.getAttribute('data-live-search');
        const table    = document.getElementById(tableId);
        if (!table) return;

        const noRowMsg = document.getElementById(tableId + '-no-results');

        let debounce;
        input.addEventListener('input', function() {
            clearTimeout(debounce);
            debounce = setTimeout(function() {
                const query = input.value.trim().toLowerCase();
                let visibleCount = 0;
                const tbody = table.querySelector('tbody') || table;

                Array.from(tbody.querySelectorAll('tr')).forEach(function(row) {
                    const text = row.textContent.toLowerCase();
                    const match = query === '' || text.includes(query);
                    row.style.display = match ? '' : 'none';
                    if (match) visibleCount++;
                });

                // Show/hide the "no results" helper row if it exists
                if (noRowMsg) {
                    noRowMsg.style.display = visibleCount === 0 ? '' : 'none';
                }
            }, 150);
        });

        // Trigger immediately if there's already a value (e.g. browser back)
        if (input.value.trim()) input.dispatchEvent(new Event('input'));
    });
}

/**
 * Helper to escape HTML characters
 */
function escapeHtml(text) {
    if (!text) return '';
    return text
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}
