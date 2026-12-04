"use strict";

/**
 * While PWA is enabled, same-site links that would open a new tab stay in the current tab, so an installed app cannot
 * capture them (as impersonation already does). Loaded by the admin panel and by the app layouts with the site URL in
 * data-app-url. External URLs, other applications on the host, downloads and modified clicks keep their behavior.
 */
window.PwaNavigation = window.PwaNavigation || {
    initialized: false,

    init: function (script) {
        if (this.initialized || !script || !script.dataset.appUrl) return;

        this.appUrl = new URL(script.dataset.appUrl, document.baseURI);
        this.basePath = this.appUrl.pathname.replace(/\/+$/, "");
        this.initialized = true;
        document.addEventListener("click", this.handleClick.bind(this), true);
    },

    handleClick: function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        var link = event.target.closest ? event.target.closest("a[href]") : null;
        if (!link || (link.getAttribute("target") || "").toLowerCase() !== "_blank" || link.hasAttribute("download")) return;

        var destination;
        try {
            destination = new URL(link.getAttribute("href"), document.baseURI);
        } catch (error) {
            return;
        }
        if (!/^https?:$/.test(destination.protocol) || destination.origin !== this.appUrl.origin) return;
        if (destination.pathname !== this.basePath && !destination.pathname.startsWith(this.basePath + "/")) return;

        // Match impersonation: avoid a new browsing context that an installed PWA can capture.
        link.setAttribute("target", "_self");
    }
};

window.PwaNavigation.init(document.currentScript);
