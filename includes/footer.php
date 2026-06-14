<?php
// Layout Footer for Buruuj Technical School
?>
            </main>
            
            <!-- Global Footer Bar -->
            <footer style="background-color: var(--bg-card); border-top: 1px solid var(--border); padding: 1rem 2rem; text-align: center; font-size: 0.85rem; color: var(--text-muted); transition: all 0.3s ease;">
                <p>&copy; <?php echo date('Y'); ?> <strong>Buruuj Technical School</strong>. All rights reserved.</p>
            </footer>
        </div>
    </div>

    <!-- Application Core Scripts -->
    <script src="/buruujbus/assets/js/main.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/main.js'); ?>"></script>
    <script src="/buruujbus/assets/js/tracking.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/tracking.js'); ?>"></script>
</body>
</html>
