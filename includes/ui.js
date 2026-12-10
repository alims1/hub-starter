/*
 * Shared UI helpers — auto-loaded by header.php on every page.
 *
 * Pages that defined their own showToast() will still work because their
 * inline <script> blocks execute AFTER this one and overwrite the global.
 * Remove the local copy when you next touch the page.
 */
(function () {
    function ensureToastContainer() {
        var c = document.getElementById('toast-container');
        if (c) return c;
        c = document.createElement('div');
        c.id = 'toast-container';
        c.className = 'fixed top-20 right-4 z-50 flex flex-col gap-2';
        document.body.appendChild(c);
        return c;
    }

    window.showToast = function (message, type) {
        type = type || 'info';
        var colors = {
            success: 'bg-green-500',
            error: 'bg-red-500',
            info: 'bg-blue-500',
            warning: 'bg-yellow-500'
        };
        var container = ensureToastContainer();
        var toast = document.createElement('div');
        toast.className = (colors[type] || colors.info) + ' text-white px-4 py-3 rounded-lg shadow-lg';
        toast.style.transition = 'opacity 0.3s';
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(function () {
            toast.style.opacity = '0';
            setTimeout(function () { toast.remove(); }, 300);
        }, 4000);
    };
})();
