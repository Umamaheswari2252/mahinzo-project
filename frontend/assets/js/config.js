/* =========================================================
   BASE URL CONFIGURATION
   Auto-detects localhost vs production
========================================================= */

const BASE_CONFIG = (() => {
    const isLocal = window.location.hostname === 'localhost' || 
                    window.location.hostname === '127.0.0.1';

    const currentScript = document.currentScript || Array.from(document.scripts).find((script) => {
        return typeof script.src === 'string'
            && /\/(?:frontend\/)?assets\/js\/config\.js(?:\?.*)?$/.test(script.src);
    });

    const detectedAssetsPath = (() => {
        if (!currentScript || !currentScript.src) {
            return null;
        }

        const scriptUrl = new URL(currentScript.src, window.location.href);
        return scriptUrl.pathname.replace(/\/js\/config\.js$/, '/');
    })();

    const basePath = isLocal ? '/mahinzo/frontend/' : '/';
    const assetsPath = detectedAssetsPath || (isLocal ? '/mahinzo/frontend/assets/' : '/assets/');
    
    return {
        basePath,
        assetsPath,
        
        // Helper functions
        url(path) {
            return basePath + path.replace(/^\//, '');
        },
        
        asset(path) {
            return assetsPath + path.replace(/^\//, '');
        },
        
        ajax(path) {
            return this.url('ajax/' + path.replace(/^\//, ''));
        }
    };
})();

// Make it globally available
window.BASE_CONFIG = BASE_CONFIG;
