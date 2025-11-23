// Dashboard Penerima JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // Auto-update time
    function updateTime() {
        const now = new Date();
        const options = { 
            weekday: 'long', 
            year: 'numeric', 
            month: 'long', 
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        };
        const timeString = now.toLocaleDateString('id-ID', options);
        
        const timeElement = document.getElementById('current-time');
        if (timeElement) {
            timeElement.textContent = 'Terakhir diperbarui: ' + timeString;
        }
    }
    
    // Update time immediately and every minute
    updateTime();
    setInterval(updateTime, 60000);
    
    // Card hover effects
    const cards = document.querySelectorAll('.card');
    cards.forEach(card => {
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-5px)';
        });
        
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    });
    
    // Table row click effects
    const tableRows = document.querySelectorAll('tbody tr');
    tableRows.forEach(row => {
        row.addEventListener('click', function() {
            this.style.backgroundColor = '#f8f9fa';
            setTimeout(() => {
                this.style.backgroundColor = '';
            }, 200);
        });
    });
    
    // Add current time element if not exists
    if (!document.getElementById('current-time')) {
        const timeElement = document.createElement('div');
        timeElement.id = 'current-time';
        timeElement.className = 'last-updated';
        
        const panel = document.querySelector('.panel');
        if (panel) {
            panel.appendChild(timeElement);
        }
        
        updateTime();
    }
    
    // Add welcome message with username
    const username = '<?php echo htmlspecialchars($_SESSION["username"] ?? "Admin"); ?>';
    const welcomeBanner = document.createElement('div');
    welcomeBanner.className = 'welcome-banner';
    welcomeBanner.innerHTML = `
        <h2>Selamat Datang, ${username}!</h2>
        <p>Berikut adalah ringkasan aktivitas dan statistik terbaru masjid Anda</p>
    `;
    
    const content = document.querySelector('.content');
    if (content) {
        const pageHead = document.querySelector('.page-head');
        if (pageHead) {
            content.insertBefore(welcomeBanner, pageHead.nextSibling);
        }
    }
    
    console.log('Dashboard Penerima loaded successfully');
});