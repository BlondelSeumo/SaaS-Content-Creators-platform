/**
 * Draws a shareable Year in review card as a 9:16 story image, in the browser.
 * The layout mirrors the recap card in the stories viewer (stories.css).
 */
/* global app */
"use strict";

var RecapCardImage = {
    width: 1080,
    height: 1920,
    // Story media fills the viewer with object-fit: cover, so text stays in a central safe area:
    // tall phones crop up to ~110px per side, short desktop windows ~200-300px top and bottom.
    padding: 168,
    safeTop: 360,
    safeBottom: 360,

    // Two-colour presets match `.story-bg--*` in stories.css; grad_default is drawn separately.
    gradients: {
        grad_purple: ["#9b3dff", "#3f51b5"],
        grad_indigo: ["#3f51b5", "#00bcd4"],
        grad_pink: ["#ff2d8d", "#9b3dff"],
        grad_blue: ["#2196f3", "#00bcd4"],
        grad_teal: ["#00bcd4", "#4caf50"]
    },

    /** The smallest image type the story uploader accepts, or null. */
    uploadType: function (allowedExtensions) {
        var allowed = String(allowedExtensions || "").toLowerCase().split(",").map(function (value) {
            return value.trim().replace(/^\./, "");
        });
        var types = [
            {extension: "jpg", mime: "image/jpeg"},
            {extension: "jpeg", mime: "image/jpeg"},
            {extension: "webp", mime: "image/webp"},
            {extension: "png", mime: "image/png"}
        ];

        for (var i = 0; i < types.length; i++) {
            if (allowed.indexOf(types[i].extension) !== -1) {
                return types[i];
            }
        }

        return null;
    },

    /** Resolves with the card image as a Blob of the given type. */
    render: function (card, preset, type) {
        var family = window.getComputedStyle(document.body).fontFamily || "sans-serif";

        return this.loadFonts(family).then(() => {
            var canvas = document.createElement("canvas");
            canvas.width = this.width;
            canvas.height = this.height;
            var ctx = canvas.getContext("2d");
            if (!ctx) {
                throw new Error("Canvas is not available");
            }

            this.paintBackground(ctx, preset);
            this.paintShapes(ctx);
            this.paintCard(ctx, card, family);

            return new Promise(function (resolve, reject) {
                canvas.toBlob(function (blob) {
                    if (blob && blob.size) {
                        resolve(blob);
                    } else {
                        reject(new Error("The card image could not be created"));
                    }
                }, type.mime, 0.92);
            });
        });
    },

    loadFonts: function (family) {
        if (!document.fonts || typeof document.fonts.load !== "function") {
            return Promise.resolve();
        }

        return Promise.all(["400", "600", "700", "800"].map(function (weight) {
            return document.fonts.load(weight + " 40px " + family).catch(function () {});
        })).then(function () {});
    },

    paintBackground: function (ctx, preset) {
        var w = this.width, h = this.height;
        var colors = this.gradients[preset];

        if (!colors) {
            // grad_default: two soft glows on a near-black base.
            ctx.fillStyle = "#0b0b10";
            ctx.fillRect(0, 0, w, h);
            this.glow(ctx, w * 0.25, h * 0.1, "rgba(255, 0, 128, 0.35)", 0.55);
            this.glow(ctx, w * 0.75, h * 0.9, "rgba(155, 61, 255, 0.35)", 0.55);
            return;
        }

        // CSS linear-gradient(135deg, ...) across the whole frame.
        var half = (w + h) * Math.SQRT1_2 / 2;
        var step = half * Math.SQRT1_2;
        var gradient = ctx.createLinearGradient(w / 2 - step, h / 2 - step, w / 2 + step, h / 2 + step);
        gradient.addColorStop(0, colors[0]);
        gradient.addColorStop(1, colors[1]);
        ctx.fillStyle = gradient;
        ctx.fillRect(0, 0, w, h);
    },

    glow: function (ctx, x, y, color, stop) {
        var w = this.width, h = this.height;
        var radius = Math.max(Math.hypot(x, y), Math.hypot(w - x, y), Math.hypot(x, h - y), Math.hypot(w - x, h - y));
        var gradient = ctx.createRadialGradient(x, y, 0, x, y, radius);
        gradient.addColorStop(0, color);
        gradient.addColorStop(stop, "rgba(0, 0, 0, 0)");
        ctx.fillStyle = gradient;
        ctx.fillRect(0, 0, w, h);
    },

    // The same soft light and outline ring as the viewer card.
    paintShapes: function (ctx) {
        var w = this.width, h = this.height;
        var blob = ctx.createRadialGradient(w * 0.925, h * 0.06, 0, w * 0.925, h * 0.06, w * 0.39);
        blob.addColorStop(0, "rgba(255, 255, 255, 0.22)");
        blob.addColorStop(1, "rgba(255, 255, 255, 0)");
        ctx.fillStyle = blob;
        ctx.fillRect(0, 0, w, h);

        ctx.beginPath();
        ctx.arc(w * 0.05, h * 0.92, w * 0.35, 0, Math.PI * 2);
        ctx.strokeStyle = "rgba(255, 255, 255, 0.16)";
        ctx.lineWidth = 3;
        ctx.stroke();
    },

    paintCard: function (ctx, card, family) {
        var w = this.width, h = this.height, pad = this.padding;
        var rtl = !!(window.app && app.direction === "rtl");
        var start = rtl ? w - pad : pad;
        var end = rtl ? pad : w - pad;
        var maxWidth = w - pad * 2;
        var lines = Array.isArray(card.lines) ? card.lines.filter(function (line) { return String(line).trim() !== ""; }) : [];

        ctx.direction = rtl ? "rtl" : "ltr";
        ctx.textBaseline = "alphabetic";
        ctx.fillStyle = "#fff";

        // Eyebrow and title
        var y = this.safeTop;
        this.setFont(ctx, 700, 34, family);
        ctx.globalAlpha = 0.85;
        this.drawLines(ctx, [String(card.eyebrow || "").toLocaleUpperCase()], start, y, 34, "start");
        ctx.globalAlpha = 1;
        y += 88;
        this.setFont(ctx, 800, 78, family);
        var title = this.wrap(ctx, String(card.title || ""), maxWidth).slice(0, 3);
        this.drawLines(ctx, title, start, y, 90, "start");
        var headBottom = y + (title.length - 1) * 90 + 36;

        // Footer: period and site name, with the summary's totals above them
        var footerY = h - this.safeBottom;
        this.setFont(ctx, 400, 32, family);
        ctx.globalAlpha = 0.8;
        this.drawLines(ctx, [String(card.period || "")], start, footerY, 32, "start");
        ctx.globalAlpha = 1;
        var site = window.app && app.siteName ? String(app.siteName) : "";
        if (site) {
            this.setFont(ctx, 700, this.fit(ctx, site, 34, maxWidth * 0.4, 700, family), family);
            this.drawLines(ctx, [site], end, footerY, 34, "end");
        }
        var detailsTop = footerY - 72;
        if (lines.length) {
            this.setFont(ctx, 600, 40, family);
            detailsTop -= lines.length * 68;
            lines.forEach((line, index) => {
                var rowY = detailsTop + 68 * index + 46;
                this.drawLines(ctx, this.wrap(ctx, String(line), maxWidth).slice(0, 1), start, rowY, 40, "start");
            });
        }
        ctx.fillStyle = "rgba(255, 255, 255, 0.25)";
        ctx.fillRect(pad, detailsTop - 24, maxWidth, 2);
        ctx.fillStyle = "#fff";

        // The figure and its unit, centred between the title and the details
        var value = String(card.value || "");
        var valueSize = value.length > 8 ? 130 : (value.length > 4 ? 230 : 380);
        this.setFont(ctx, 800, valueSize, family);
        var valueLines = this.wrap(ctx, value, maxWidth).slice(0, 2);
        valueSize = this.fitLines(ctx, valueLines, valueSize, maxWidth, 800, family);
        this.setFont(ctx, 600, 46, family);
        var unit = card.unit ? this.wrap(ctx, String(card.unit), maxWidth).slice(0, 2) : [];
        var valueLead = Math.round(valueSize * 0.95);
        var blockHeight = valueLead * valueLines.length + (unit.length ? 24 + unit.length * 58 : 0);
        var top = Math.max(headBottom + 60, headBottom + (detailsTop - 24 - headBottom - blockHeight) / 2);

        ctx.save();
        ctx.shadowColor = "rgba(0, 0, 0, 0.25)";
        ctx.shadowBlur = 60;
        ctx.shadowOffsetY = 20;
        this.setFont(ctx, 800, valueSize, family);
        this.drawLines(ctx, valueLines, start, top + valueLead * 0.82, valueLead, "start");
        ctx.restore();

        if (unit.length) {
            this.setFont(ctx, 600, 46, family);
            ctx.globalAlpha = 0.9;
            this.drawLines(ctx, unit, start, top + valueLead * valueLines.length + 24 + 46, 58, "start");
            ctx.globalAlpha = 1;
        }
    },

    setFont: function (ctx, weight, size, family) {
        ctx.font = weight + " " + size + "px " + family;
    },

    drawLines: function (ctx, lines, x, y, lineHeight, align) {
        ctx.textAlign = align;
        lines.forEach(function (line, index) {
            ctx.fillText(line, x, y + index * lineHeight);
        });
    },

    /** Word-wraps text to a width; a word wider than the line is broken by characters. */
    wrap: function (ctx, text, maxWidth) {
        var lines = [];
        var line = "";

        String(text).split(/\s+/).filter(Boolean).forEach(function (word) {
            var candidate = line ? line + " " + word : word;
            if (ctx.measureText(candidate).width <= maxWidth) {
                line = candidate;
                return;
            }
            if (line) {
                lines.push(line);
            }
            line = "";
            Array.from(word).forEach(function (character) {
                if (line && ctx.measureText(line + character).width > maxWidth) {
                    lines.push(line);
                    line = "";
                }
                line += character;
            });
        });
        if (line) {
            lines.push(line);
        }

        return lines.length ? lines : [""];
    },

    /** Largest font size, from `size` down, at which every line fits the width. */
    fitLines: function (ctx, lines, size, maxWidth, weight, family) {
        while (size > 48) {
            this.setFont(ctx, weight, size, family);
            if (lines.every(function (line) { return ctx.measureText(line).width <= maxWidth; })) {
                break;
            }
            size -= 8;
        }

        return size;
    },

    fit: function (ctx, text, size, maxWidth, weight, family) {
        return this.fitLines(ctx, [text], size, maxWidth, weight, family);
    }
};

window.RecapCardImage = RecapCardImage;
