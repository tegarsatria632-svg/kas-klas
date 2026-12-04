{{-- AI Chatbot Floating Widget --}}
{{-- Asisten Virtual untuk informasi keuangan kas dan akademik --}}

<style>
    /* ===== CHATBOT FLOATING BUTTON ===== */
    #chatbot-fab {
        position: fixed;
        bottom: 24px;
        right: 24px;
        z-index: 9998;
        width: 60px;
        height: 60px;
        border-radius: 50%;
        background: #ffffff;
        color: #3143da;
        border: 2px solid #dbeafe;
        padding: 0;
        cursor: grab;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: visible;
        box-shadow: 0 10px 28px rgba(49, 67, 218, 0.22), 0 3px 10px rgba(15, 23, 42, 0.12);
        transition: transform 0.25s ease, opacity 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        touch-action: none;
        user-select: none;
        -webkit-user-select: none;
    }

    #chatbot-fab:focus-visible {
        outline: 3px solid #3143da;
        outline-offset: 3px;
    }

    #chatbot-fab.is-dragging {
        cursor: grabbing !important;
        transition: none !important;
        box-shadow: 0 16px 40px rgba(49, 67, 218, 0.32) !important;
    }

    #chatbot-fab.is-dragging .chatbot-fab-mascot,
    #chatbot-fab.is-dragging .chatbot-hy-bubble {
        animation: none !important;
    }

    #chatbot-fab.is-dragging .chatbot-hy-bubble {
        opacity: 0.4;
    }

    #chatbot-fab.chatbot-fab-hidden {
        opacity: 0 !important;
        pointer-events: none !important;
        transform: scale(0) !important;
    }

    #chatbot-fab:hover:not(.is-dragging):not(.chatbot-fab-hidden) {
        transform: scale(1.07);
        border-color: #3143da;
        box-shadow: 0 14px 34px rgba(49, 67, 218, 0.3), 0 4px 12px rgba(15, 23, 42, 0.14);
    }

    #chatbot-fab:active:not(.is-dragging) {
        transform: scale(0.95);
    }

    #chatbot-fab .chatbot-fab-mascot {
        position: relative;
        width: 48px;
        height: 48px;
        border-radius: 50%;
        display: block;
        pointer-events: none;
        animation: chatbot-mascot-alive 3.4s ease-in-out infinite;
        transition: transform 0.25s ease;
        transform-origin: center bottom;
    }

    #chatbot-fab:hover:not(.is-dragging) .chatbot-fab-mascot {
        animation-play-state: paused;
        transform: scale(1.08) rotate(-5deg);
    }

    /* Stage wajah maskot dengan lapisan mata SVG realistis (buka-tutup & melirik natural) */
    .chatbot-mascot-stage {
        position: relative;
        display: block;
        width: 100%;
        height: 100%;
        pointer-events: none;
    }

    .chatbot-mascot-stage img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        display: block;
        border-radius: 50%;
    }

    .chatbot-mascot-stage .chatbot-eyes-svg {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        display: block;
        pointer-events: none;
    }

    .chatbot-eyes-svg .mascot-pupil-group {
        animation: chatbot-pupil-glance 6.8s ease-in-out infinite;
    }

    .chatbot-eyes-svg .mascot-lid-top {
        transform-box: fill-box;
        transform-origin: center top;
        transform: scaleY(0);
        animation: chatbot-lid-blink 5.4s cubic-bezier(0.4, 0, 0.2, 1) infinite;
        transition: transform 0.18s ease;
    }

    .chatbot-eyes-svg .mascot-lid-bottom {
        transform-box: fill-box;
        transform-origin: center bottom;
        transform: scaleY(0);
        animation: chatbot-lid-bottom-blink 5.4s cubic-bezier(0.4, 0, 0.2, 1) infinite;
        transition: transform 0.18s ease;
    }

    .chatbot-eyes-svg .mascot-closed-arcs {
        opacity: 0;
        animation: chatbot-arc-blink 5.4s ease-in-out infinite;
        transition: opacity 0.18s ease;
    }

    /* Saat hover FAB: maskot tersenyum ramah menyapa dengan mata lengkung */
    #chatbot-fab:hover:not(.is-dragging) .mascot-lid-top {
        animation: none;
        transform: scaleY(1);
    }

    #chatbot-fab:hover:not(.is-dragging) .mascot-lid-bottom {
        animation: none;
        transform: scaleY(0.75);
    }

    #chatbot-fab:hover:not(.is-dragging) .mascot-closed-arcs {
        animation: none;
        opacity: 1;
    }

    #chatbot-fab.is-dragging .mascot-pupil-group,
    #chatbot-fab.is-dragging .mascot-lid-top,
    #chatbot-fab.is-dragging .mascot-lid-bottom,
    #chatbot-fab.is-dragging .mascot-closed-arcs {
        animation-play-state: paused !important;
    }

    @keyframes chatbot-pupil-glance {
        0%, 22% { transform: translate(0px, 0px); }
        28%, 48% { transform: translate(-2.2px, -0.6px); }
        54%, 68% { transform: translate(2.2px, 0.4px); }
        74%, 84% { transform: translate(0px, -1px); }
        90%, 100% { transform: translate(0px, 0px); }
    }

    @keyframes chatbot-lid-blink {
        0%, 33% { transform: scaleY(0); }
        36.2% { transform: scaleY(1); }
        38.4% { transform: scaleY(1); }
        41.6% { transform: scaleY(0); }
        74% { transform: scaleY(0); }
        76.8% { transform: scaleY(1); }
        79.8% { transform: scaleY(0); }
        82.4% { transform: scaleY(1); }
        85.8%, 100% { transform: scaleY(0); }
    }

    @keyframes chatbot-lid-bottom-blink {
        0%, 33% { transform: scaleY(0); }
        36.2%, 38.4% { transform: scaleY(0.7); }
        41.6%, 74% { transform: scaleY(0); }
        76.8% { transform: scaleY(0.65); }
        79.8% { transform: scaleY(0); }
        82.4% { transform: scaleY(0.7); }
        85.8%, 100% { transform: scaleY(0); }
    }

    @keyframes chatbot-arc-blink {
        0%, 34.8% { opacity: 0; }
        36%, 38.8% { opacity: 1; }
        40.4%, 75.4% { opacity: 0; }
        76.6%, 78.2% { opacity: 1; }
        79.4%, 81.2% { opacity: 0; }
        82.2%, 84% { opacity: 1; }
        85.4%, 100% { opacity: 0; }
    }

    /* Bubble sapaan HY yang menyatu & bergerak hidup bersama maskot */
    #chatbot-fab .chatbot-hy-bubble {
        position: absolute;
        bottom: calc(100% + 9px);
        right: 2px;
        background: #3143da;
        color: #ffffff;
        font-family: 'Plus Jakarta Sans', sans-serif;
        font-size: 11.5px;
        font-weight: 800;
        line-height: 1;
        letter-spacing: 0.04em;
        padding: 6px 10px;
        border-radius: 12px 12px 3px 12px;
        white-space: nowrap;
        pointer-events: none;
        box-shadow: 0 6px 16px rgba(49, 67, 218, 0.3);
        border: 1.5px solid #ffffff;
        animation: chatbot-hy-wave 3.4s ease-in-out infinite;
        transition: opacity 0.2s ease, transform 0.2s ease;
    }

    #chatbot-fab .chatbot-hy-bubble::after {
        content: '';
        position: absolute;
        top: 100%;
        right: 11px;
        border-width: 6px 5px 0 5px;
        border-style: solid;
        border-color: #3143da transparent transparent transparent;
    }

    #chatbot-fab.hy-below .chatbot-hy-bubble {
        bottom: auto;
        top: calc(100% + 9px);
        border-radius: 12px 3px 12px 12px;
    }

    #chatbot-fab.hy-below .chatbot-hy-bubble::after {
        top: auto;
        bottom: 100%;
        border-width: 0 5px 6px 5px;
        border-color: transparent transparent #3143da transparent;
    }

    #chatbot-fab.hy-left .chatbot-hy-bubble {
        right: auto;
        left: 2px;
        border-radius: 12px 12px 12px 3px;
    }

    #chatbot-fab.hy-left .chatbot-hy-bubble::after {
        right: auto;
        left: 11px;
    }

    #chatbot-fab:hover:not(.is-dragging) .chatbot-hy-bubble {
        background: #2232b8;
    }

    #chatbot-fab:hover:not(.is-dragging) .chatbot-hy-bubble::after {
        border-top-color: #2232b8;
    }

    #chatbot-fab.hy-below:hover:not(.is-dragging) .chatbot-hy-bubble::after {
        border-top-color: transparent;
        border-bottom-color: #2232b8;
    }

    #chatbot-fab .chatbot-fab-badge {
        pointer-events: none;
        position: absolute;
        bottom: 1px;
        right: 1px;
        width: 13px;
        height: 13px;
        border-radius: 50%;
        background: #10b981;
        border: 2.5px solid #ffffff;
    }

    @keyframes chatbot-mascot-alive {
        0%, 100% { transform: translateY(0) rotate(0deg) scale(1); }
        25% { transform: translateY(-2.5px) rotate(-4deg) scale(1.03); }
        50% { transform: translateY(-1px) rotate(3deg) scale(1.01); }
        75% { transform: translateY(-2px) rotate(-2deg) scale(1.02); }
    }

    @keyframes chatbot-hy-wave {
        0%, 100% { transform: translateY(0) scale(1); }
        25% { transform: translateY(-3px) scale(1.04); }
        50% { transform: translateY(-1px) scale(1); }
        75% { transform: translateY(-2px) scale(1.02); }
    }

    @keyframes chatbot-badge-blink {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.5; }
    }

    /* Respect prefers-reduced-motion (R-18, R-37, R-39, WCAG 2.3.3) */
    @media (prefers-reduced-motion: reduce) {
        #chatbot-fab, #chatbot-fab .chatbot-fab-mascot, #chatbot-fab .chatbot-hy-bubble, #chatbot-fab .chatbot-fab-badge, .chatbot-typing-dots span,
        .chatbot-eyes-svg .mascot-pupil-group, .chatbot-eyes-svg .mascot-lid-top, .chatbot-eyes-svg .mascot-lid-bottom, .chatbot-eyes-svg .mascot-closed-arcs {
            animation: none !important;
            transition: none !important;
        }
        #chatbot-panel {
            transition: opacity 0.1s linear !important;
            transform: none !important;
        }
    }

    /* ===== CHATBOT PANEL ===== */
    #chatbot-panel {
        position: fixed;
        bottom: 92px;
        right: 24px;
        z-index: 9999;
        width: 400px;
        max-width: calc(100vw - 32px);
        height: 560px;
        max-height: calc(100vh - 120px);
        max-height: calc(100dvh - 120px);
        background: #fff;
        border-radius: 20px;
        box-shadow: 0 24px 80px rgba(15, 23, 42, 0.2), 0 8px 24px rgba(15, 23, 42, 0.12), 0 0 0 1px rgba(148, 163, 184, 0.15);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        opacity: 0;
        visibility: hidden;
        transform: translateY(20px) scale(0.95);
        transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    }

    #chatbot-panel.chatbot-open {
        opacity: 1;
        visibility: visible;
        transform: translateY(0) scale(1);
    }

    #chatbot-panel.is-positioned {
        bottom: auto !important;
        right: auto !important;
    }

    /* ===== CHATBOT HEADER (DRAGGABLE) ===== */
    .chatbot-header {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 60%, #334155 100%);
        padding: 8px 16px 14px;
        display: flex;
        flex-direction: column;
        flex-shrink: 0;
        cursor: grab;
        user-select: none;
        -webkit-user-select: none;
        touch-action: none;
    }

    .chatbot-header:active, #chatbot-panel.panel-is-dragging .chatbot-header {
        cursor: grabbing !important;
    }

    .chatbot-drag-handle-bar {
        display: flex;
        justify-content: center;
        align-items: center;
        width: 100%;
        padding: 2px 0 8px;
        cursor: grab;
    }

    .chatbot-drag-handle-pill {
        width: 38px;
        height: 4px;
        background: rgba(255, 255, 255, 0.3);
        border-radius: 9999px;
        transition: all 0.2s ease;
    }

    .chatbot-header:hover .chatbot-drag-handle-pill,
    #chatbot-panel.panel-is-dragging .chatbot-drag-handle-pill {
        background: rgba(255, 255, 255, 0.7);
        width: 48px;
    }

    .chatbot-header-main {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
    }

    .chatbot-header-left {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .chatbot-avatar {
        width: 38px;
        height: 38px;
        border-radius: 12px;
        background: #ffffff;
        border: 1.5px solid rgba(255, 255, 255, 0.9);
        padding: 3px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        overflow: hidden;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.2);
    }

    .chatbot-avatar img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        display: block;
    }

    .chatbot-header-info h3 {
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        margin: 0;
        letter-spacing: -0.01em;
    }

    .chatbot-header-info p {
        color: #94a3b8;
        font-size: 10.5px;
        margin: 2px 0 0;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .chatbot-header-info p .chatbot-online-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #10b981;
        display: inline-block;
        animation: chatbot-badge-blink 2s ease-in-out infinite;
    }

    .chatbot-header-actions {
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .chatbot-header-actions button {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: none;
        background: rgba(255, 255, 255, 0.08);
        color: #94a3b8;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
    }

    .chatbot-header-actions button:hover {
        background: rgba(255, 255, 255, 0.15);
        color: #fff;
    }

    .chatbot-header-actions button svg {
        width: 15px;
        height: 15px;
    }

    /* ===== CHATBOT MESSAGES ===== */
    .chatbot-messages {
        flex: 1;
        overflow-y: auto;
        padding: 16px;
        display: flex;
        flex-direction: column;
        gap: 12px;
        background: #f8fafc;
        scroll-behavior: smooth;
    }

    .chatbot-messages::-webkit-scrollbar {
        width: 5px;
    }

    .chatbot-messages::-webkit-scrollbar-track {
        background: transparent;
    }

    .chatbot-messages::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 10px;
    }

    .chatbot-messages::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }

    /* Message Bubbles */
    .chatbot-msg {
        display: flex;
        gap: 8px;
        max-width: 95%;
        min-width: 0;
        animation: chatbot-msg-in 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    }

    @keyframes chatbot-msg-in {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .chatbot-msg.chatbot-msg-user {
        align-self: flex-end;
        flex-direction: row-reverse;
    }

    .chatbot-msg-avatar {
        width: 30px;
        height: 30px;
        border-radius: 9px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 800;
        margin-top: 2px;
        letter-spacing: 0.5px;
        box-shadow: 0 2px 5px rgba(15, 23, 42, 0.12);
        user-select: none;
    }

    .chatbot-msg-ai .chatbot-msg-avatar {
        background: #ffffff;
        color: #3143da;
        border: 1px solid #dbeafe;
        padding: 2px;
        overflow: hidden;
    }

    .chatbot-msg-ai .chatbot-msg-avatar img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        display: block;
    }

    .chatbot-msg-user .chatbot-msg-avatar {
        color: #fff;
        border: 1px solid rgba(255,255,255,0.25);
    }

    .chatbot-avatar-admin {
        background: linear-gradient(135deg, #7c3aed 0%, #4338ca 100%) !important;
    }

    .chatbot-avatar-bendahara {
        background: linear-gradient(135deg, #059669 0%, #0d9488 100%) !important;
    }

    .chatbot-avatar-ketua {
        background: linear-gradient(135deg, #0284c7 0%, #2563eb 100%) !important;
    }

    .chatbot-avatar-mahasiswa {
        background: linear-gradient(135deg, #1e293b 0%, #3b82f6 100%) !important;
    }

    /* Message Header Metadata */
    .chatbot-msg-meta {
        display: flex;
        align-items: center;
        gap: 5px;
        margin-bottom: 3px;
        font-size: 10.5px;
    }

    .chatbot-msg-user .chatbot-msg-meta {
        justify-content: flex-end;
    }

    .chatbot-msg-name {
        font-weight: 700;
        color: #475569;
    }

    .chatbot-msg-tag {
        font-size: 9px;
        font-weight: 700;
        padding: 1px 5px;
        border-radius: 4px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    .chatbot-tag-admin { background: #f3e8ff; color: #7e22ce; }
    .chatbot-tag-bendahara { background: #dcfce7; color: #15803d; }
    .chatbot-tag-ketua { background: #e0f2fe; color: #0369a1; }
    .chatbot-tag-mahasiswa { background: #f1f5f9; color: #475569; }
    .chatbot-tag-ai { background: #e0e7ff; color: #4338ca; }

    .chatbot-msg-bubble {
        padding: 8px 12px;
        border-radius: 14px;
        font-size: 12.5px;
        line-height: 1.45;
        word-break: break-word;
        overflow-wrap: break-word;
        white-space: normal;
        hyphens: auto;
        min-width: 0;
        width: fit-content;
        max-width: 100%;
        text-align: left;
        box-sizing: border-box;
    }

    .chatbot-msg-ai .chatbot-msg-bubble {
        background: #fff;
        color: #334155;
        border: 1px solid #e2e8f0;
        border-top-left-radius: 4px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        text-align: left;
    }

    .chatbot-msg-user .chatbot-msg-bubble {
        background: linear-gradient(135deg, #1e293b, #334155);
        color: #f1f5f9;
        border-top-right-radius: 4px;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.15);
        text-align: left;
    }

    .chatbot-msg-bubble p {
        margin: 0 0 6px;
    }

    .chatbot-msg-bubble p:last-child {
        margin-bottom: 0;
    }

    .chatbot-msg-bubble ul,
    .chatbot-msg-bubble ol {
        margin: 4px 0;
        padding-left: 18px;
    }

    .chatbot-msg-bubble li {
        margin-bottom: 2px;
    }

    .chatbot-msg-bubble strong {
        font-weight: 700;
        color: #0f172a;
    }

    .chatbot-msg-user .chatbot-msg-bubble strong {
        color: #fff;
    }

    .chatbot-msg-bubble code {
        background: #f1f5f9;
        padding: 1px 5px;
        border-radius: 4px;
        font-size: 11.5px;
        font-family: 'Courier New', monospace;
        color: #6366f1;
    }

    .chatbot-msg-user .chatbot-msg-bubble code {
        background: rgba(255,255,255,0.15);
        color: #c7d2fe;
    }

    .chatbot-msg-time {
        font-size: 9.5px;
        color: #94a3b8;
        margin-top: 4px;
        display: block;
    }

    .chatbot-msg-user .chatbot-msg-time {
        text-align: right;
    }

    /* Typing Indicator */
    .chatbot-typing {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 4px 0;
    }

    .chatbot-typing-dots {
        display: flex;
        align-items: center;
        gap: 4px;
        background: #fff;
        border: 1px solid #e2e8f0;
        padding: 10px 16px;
        border-radius: 14px;
        border-top-left-radius: 4px;
    }

    .chatbot-typing-dots span {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #94a3b8;
        animation: chatbot-typing-bounce 1.4s ease-in-out infinite;
    }

    .chatbot-typing-dots span:nth-child(2) {
        animation-delay: 0.15s;
    }

    .chatbot-typing-dots span:nth-child(3) {
        animation-delay: 0.3s;
    }

    @keyframes chatbot-typing-bounce {
        0%, 60%, 100% { transform: translateY(0); background: #cbd5e1; }
        30% { transform: translateY(-6px); background: #6366f1; }
    }

    /* Welcome Card */
    .chatbot-welcome {
        background: linear-gradient(135deg, #eef2ff, #e0e7ff);
        border: 1px solid #c7d2fe;
        border-radius: 14px;
        padding: 18px;
        text-align: center;
    }

    .chatbot-welcome-icon {
        width: 54px;
        height: 54px;
        border-radius: 50%;
        background: #ffffff;
        border: 2px solid #dbeafe;
        padding: 5px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 10px;
        overflow: hidden;
        box-shadow: 0 4px 12px rgba(49, 67, 218, 0.14);
    }

    .chatbot-welcome-icon img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        display: block;
    }

    .chatbot-welcome h4 {
        font-size: 13px;
        font-weight: 800;
        color: #1e293b;
        margin: 0 0 4px;
    }

    .chatbot-welcome p {
        font-size: 11.5px;
        color: #475569;
        margin: 0 0 14px;
        line-height: 1.5;
    }

    .chatbot-quick-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        justify-content: center;
    }

    .chatbot-quick-btn {
        padding: 6px 12px;
        border-radius: 20px;
        border: 1px solid #c7d2fe;
        background: #fff;
        color: #4338ca;
        font-size: 11px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .chatbot-quick-btn:hover {
        background: #4338ca;
        color: #fff;
        border-color: #4338ca;
        transform: translateY(-1px);
        box-shadow: 0 2px 8px rgba(67, 56, 202, 0.25);
    }

    .chatbot-copy-wa-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 12px;
        border-radius: 8px;
        border: 1px solid #86efac;
        background: #f0fdf4;
        color: #15803d;
        font-size: 11.5px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
    }

    .chatbot-copy-wa-btn:hover {
        background: #dcfce7;
        border-color: #4ade80;
        color: #166534;
        transform: translateY(-1px);
        box-shadow: 0 3px 8px rgba(22, 163, 74, 0.18);
    }

    .chatbot-copy-wa-btn:active {
        transform: translateY(0);
    }

    .chatbot-excel-download-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        color: #ffffff !important;
        text-decoration: none !important;
        font-size: 11.5px;
        font-weight: 700;
        padding: 8px 14px;
        border-radius: 8px;
        margin-top: 8px;
        box-shadow: 0 3px 10px rgba(16, 185, 129, 0.35);
        transition: all 0.2s ease;
    }

    .chatbot-excel-download-btn:hover {
        background: linear-gradient(135deg, #059669 0%, #047857 100%);
        transform: translateY(-1px);
        box-shadow: 0 5px 14px rgba(16, 185, 129, 0.45);
        color: #ffffff !important;
    }

    /* ===== CHATBOT INPUT ===== */
    .chatbot-input-area {
        padding: 12px 14px;
        background: #fff;
        border-top: 1px solid #e2e8f0;
        flex-shrink: 0;
    }

    .chatbot-input-wrapper {
        display: flex;
        align-items: center;
        gap: 8px;
        background: #f8fafc;
        border: 1.5px solid #e2e8f0;
        border-radius: 14px;
        padding: 4px 6px 4px 14px;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .chatbot-input-wrapper:focus-within {
        border-color: #6366f1;
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
    }

    .chatbot-input-wrapper input {
        flex: 1;
        border: none;
        outline: none;
        background: transparent;
        font-size: 12.5px;
        font-family: 'Plus Jakarta Sans', sans-serif;
        color: #1e293b;
        padding: 8px 0;
    }

    .chatbot-input-wrapper input::placeholder {
        color: #94a3b8;
    }

    .chatbot-send-btn {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        border: none;
        background: linear-gradient(135deg, #1e293b, #334155);
        color: #fff;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
        flex-shrink: 0;
    }

    .chatbot-send-btn:hover {
        background: linear-gradient(135deg, #0f172a, #1e293b);
        transform: scale(1.05);
    }

    .chatbot-send-btn:active {
        transform: scale(0.95);
    }

    .chatbot-send-btn:disabled {
        opacity: 0.4;
        cursor: not-allowed;
        transform: none;
    }

    .chatbot-send-btn svg {
        width: 16px;
        height: 16px;
    }

    @if(auth()->check() && in_array(auth()->user()->role ?? 'mahasiswa', ['admin', 'ketua', 'bendahara'], true))
    .chatbot-attach-btn {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        border: 1px solid transparent;
        background: transparent;
        color: #334155;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background-color 0.18s ease, color 0.18s ease, border-color 0.18s ease;
        flex-shrink: 0;
        padding: 0;
    }

    .chatbot-attach-btn:hover:not(:disabled) {
        background: #e2e8f0;
        color: #0f172a;
    }

    .chatbot-attach-btn:active:not(:disabled) {
        background: #cbd5e1;
    }

    .chatbot-attach-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    .chatbot-attach-btn svg {
        width: 17px;
        height: 17px;
    }

    .chatbot-attach-btn.is-lens-btn {
        color: #3143da;
    }

    .chatbot-attach-btn.is-lens-btn:hover:not(:disabled) {
        background: #e0e7ff;
        color: #1d4ed8;
    }

    .chatbot-file-staging {
        display: none;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
        padding: 7px 10px;
        border-radius: 10px;
        background: #f8fafc;
        border: 1px solid #cbd5e1;
    }

    .chatbot-file-staging.is-visible {
        display: flex;
    }

    .chatbot-file-staging-meta {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        flex: 1;
    }

    .chatbot-file-staging-thumb {
        width: 36px;
        height: 36px;
        border-radius: 7px;
        object-fit: cover;
        border: 1px solid #cbd5e1;
        flex-shrink: 0;
        background: #e2e8f0;
    }

    .chatbot-file-staging-icon {
        width: 36px;
        height: 36px;
        border-radius: 7px;
        background: #e0e7ff;
        color: #3143da;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .chatbot-file-staging-name {
        font-size: 11.5px;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .chatbot-file-staging-sub {
        font-size: 10.5px;
        color: #475569;
    }

    .chatbot-file-remove-btn {
        width: 30px;
        height: 30px;
        border-radius: 7px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .chatbot-file-remove-btn:hover {
        background: #fef2f2;
        border-color: #fca5a5;
        color: #991b1b;
    }

    .chatbot-drop-overlay {
        display: none;
        position: absolute;
        inset: 0;
        z-index: 40;
        background: rgba(15, 23, 42, 0.88);
        color: #ffffff;
        align-items: center;
        justify-content: center;
        padding: 20px;
        text-align: center;
    }

    .chatbot-drop-overlay.is-active {
        display: flex;
    }

    .chatbot-drop-box {
        border: 2px dashed #93c5fd;
        border-radius: 14px;
        padding: 24px 18px;
        max-width: 300px;
        background: rgba(30, 41, 59, 0.92);
    }

    .chatbot-drop-box strong {
        display: block;
        font-size: 13.5px;
        margin-bottom: 4px;
        color: #ffffff;
    }

    .chatbot-drop-box span {
        font-size: 11.5px;
        color: #e2e8f0;
    }

    /* Interactive document draft card inside chat messages */
    .chatbot-draft-card {
        margin-top: 8px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 12px;
        color: #0f172a;
    }

    .chatbot-draft-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
    }

    .chatbot-draft-title {
        font-size: 12.5px;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
        line-height: 1.3;
    }

    .chatbot-draft-badge {
        font-size: 10px;
        font-weight: 700;
        padding: 2px 7px;
        border-radius: 6px;
        white-space: nowrap;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
    }

    .chatbot-draft-badge.is-high {
        background: #f0fdf4;
        border-color: #86efac;
        color: #166534;
    }

    .chatbot-draft-badge.is-warn {
        background: #fffbeb;
        border-color: #fcd34d;
        color: #92400e;
    }

    .chatbot-draft-alert {
        margin: 8px 0;
        padding: 8px 10px;
        border-radius: 8px;
        background: #fffbeb;
        border: 1px solid #fcd34d;
        color: #92400e;
        font-size: 11px;
        line-height: 1.45;
    }

    .chatbot-draft-preview-row {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 10px;
    }

    .chatbot-draft-thumb-btn {
        padding: 0;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        overflow: hidden;
        background: #f8fafc;
        cursor: pointer;
        flex-shrink: 0;
        display: block;
    }

    .chatbot-draft-thumb-btn img {
        display: block;
        width: 72px;
        height: 54px;
        object-fit: cover;
    }

    .chatbot-draft-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
        margin-bottom: 10px;
    }

    .chatbot-draft-field {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }

    .chatbot-draft-field.is-full {
        grid-column: 1 / -1;
    }

    .chatbot-draft-field label {
        font-size: 10.5px;
        font-weight: 700;
        color: #334155;
    }

    .chatbot-draft-field input,
    .chatbot-draft-field select {
        width: 100%;
        box-sizing: border-box;
        padding: 7px 8px;
        border-radius: 8px;
        border: 1px solid #94a3b8;
        background: #ffffff;
        color: #0f172a;
        font-size: 12px;
        font-family: 'Plus Jakarta Sans', sans-serif;
    }

    .chatbot-draft-weeks {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .chatbot-draft-week-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 8px;
        border-radius: 7px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
        font-size: 11px;
        font-weight: 600;
        cursor: pointer;
    }

    .chatbot-draft-week-chip.is-paid {
        background: #f0fdf4;
        border-color: #86efac;
        color: #166534;
        cursor: not-allowed;
        opacity: 0.85;
    }

    .chatbot-draft-stats {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-bottom: 8px;
        font-size: 11px;
        font-weight: 700;
    }

    .chatbot-stat-pill {
        padding: 3px 8px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
    }

    .chatbot-stat-pill.is-ready {
        background: #f0fdf4;
        border-color: #86efac;
        color: #166534;
    }

    .chatbot-stat-pill.is-skip {
        background: #fffbeb;
        border-color: #fcd34d;
        color: #92400e;
    }

    .chatbot-stat-pill.is-error {
        background: #fef2f2;
        border-color: #fca5a5;
        color: #991b1b;
    }

    .chatbot-draft-table-wrap {
        max-height: 210px;
        overflow: auto;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        margin-bottom: 10px;
        background: #ffffff;
    }

    .chatbot-draft-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11px;
        text-align: left;
    }

    .chatbot-draft-table th {
        position: sticky;
        top: 0;
        background: #f8fafc;
        color: #334155;
        font-weight: 700;
        padding: 6px 7px;
        border-bottom: 1px solid #cbd5e1;
        white-space: nowrap;
    }

    .chatbot-draft-table td {
        padding: 6px 7px;
        border-bottom: 1px solid #e2e8f0;
        color: #0f172a;
        vertical-align: top;
    }

    .chatbot-row-status {
        display: inline-block;
        padding: 2px 6px;
        border-radius: 5px;
        font-size: 10px;
        font-weight: 700;
    }

    .chatbot-row-status.is-ready { background: #f0fdf4; color: #166534; }
    .chatbot-row-status.is-skip { background: #fffbeb; color: #92400e; }
    .chatbot-row-status.is-error { background: #fef2f2; color: #991b1b; }

    .chatbot-draft-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .chatbot-draft-confirm-btn {
        flex: 1;
        min-height: 38px;
        padding: 8px 12px;
        border-radius: 9px;
        border: none;
        background: #047857;
        color: #ffffff;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: background-color 0.18s ease;
    }

    .chatbot-draft-confirm-btn:hover:not(:disabled) {
        background: #065f46;
    }

    .chatbot-draft-confirm-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .chatbot-draft-cancel-btn {
        min-height: 38px;
        padding: 8px 12px;
        border-radius: 9px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: background-color 0.18s ease;
    }

    .chatbot-draft-cancel-btn:hover:not(:disabled) {
        background: #e2e8f0;
        color: #0f172a;
    }

    /* Live Lens camera scanner modal (Light-surface aligned, draggable, WCAG AA, 3 breakpoints) */
    #chatbot-lens-modal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 100020;
        background: rgba(15, 23, 42, 0.52);
        align-items: center;
        justify-content: center;
        padding: 18px;
    }

    #chatbot-lens-modal.is-open {
        display: flex;
    }

    #chatbot-lens-modal :focus-visible {
        outline: 2px solid #0f172a !important;
        outline-offset: 2px !important;
    }

    .chatbot-input-wrapper.has-doc-tools {
        padding-left: 6px;
        gap: 6px;
    }

    .lens-shell {
        width: 100%;
        max-width: 520px;
        max-height: calc(100dvh - 36px);
        background: #ffffff;
        color: #0f172a;
        border-radius: 16px;
        border: 1px solid #cbd5e1;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: 0 20px 44px rgba(15, 23, 42, 0.22);
        will-change: transform;
    }

    .lens-shell.is-dragging {
        user-select: none;
        -webkit-user-select: none;
    }

    .lens-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 12px 14px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        flex-shrink: 0;
        cursor: grab;
        user-select: none;
        -webkit-user-select: none;
        touch-action: none;
    }

    .lens-topbar.is-dragging {
        cursor: grabbing;
    }

    .lens-drag-lead {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
        flex: 1;
    }

    .lens-grip-handle {
        width: 28px;
        height: 44px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #475569;
        flex-shrink: 0;
        cursor: grab;
        background: transparent;
        border: 1px solid transparent;
        padding: 0;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }

    .lens-grip-handle:hover {
        background: #e2e8f0;
        color: #0f172a;
    }

    .lens-topbar.is-dragging .lens-grip-handle {
        cursor: grabbing;
        background: #e2e8f0;
        color: #0f172a;
    }

    .lens-topbar-title {
        min-width: 0;
        flex: 1;
    }

    .lens-topbar-title h4 {
        margin: 0;
        font-size: clamp(0.875rem, 1.2vw, 0.95rem);
        font-weight: 800;
        color: #0f172a;
        line-height: 1.25;
    }

    .lens-topbar-title p {
        margin: 2px 0 0;
        font-size: 0.75rem;
        color: #475569;
        line-height: 1.35;
    }

    .lens-topbar-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
    }

    .lens-icon-btn {
        min-width: 44px;
        min-height: 44px;
        border-radius: 10px;
        border: 1px solid #64748b;
        background: #ffffff;
        color: #0f172a;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease;
    }

    .lens-icon-btn:hover:not(:disabled) {
        background: #f1f5f9;
        border-color: #0f172a;
    }

    .lens-icon-btn:active:not(:disabled) {
        background: #e2e8f0;
        transform: scale(0.97);
    }

    .lens-icon-btn.is-active {
        background: #1d4ed8;
        border-color: #1d4ed8;
        color: #ffffff;
    }

    .lens-icon-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .lens-stage {
        position: relative;
        width: 100%;
        aspect-ratio: 4 / 3;
        min-height: 220px;
        max-height: 46dvh;
        background: #020617;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .lens-stage video,
    .lens-stage img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .lens-stage img {
        display: none;
        object-fit: contain;
        background: #020617;
    }

    .lens-reticle {
        position: absolute;
        inset: 12% 9%;
        pointer-events: none;
    }

    .lens-corner {
        position: absolute;
        width: 22px;
        height: 22px;
        border-color: #ffffff;
        border-style: solid;
    }

    .lens-corner.tl { top: 0; left: 0; border-width: 3px 0 0 3px; border-top-left-radius: 6px; }
    .lens-corner.tr { top: 0; right: 0; border-width: 3px 3px 0 0; border-top-right-radius: 6px; }
    .lens-corner.bl { bottom: 0; left: 0; border-width: 0 0 3px 3px; border-bottom-left-radius: 6px; }
    .lens-corner.br { bottom: 0; right: 0; border-width: 0 3px 3px 0; border-bottom-right-radius: 6px; }

    .lens-scan-line {
        display: none;
        position: absolute;
        left: 6%;
        right: 6%;
        height: 2px;
        background: #93c5fd;
        top: 12%;
    }

    .lens-reticle.is-scanning .lens-scan-line {
        display: block;
    }

    @media (prefers-reduced-motion: no-preference) {
        .lens-reticle.is-scanning .lens-scan-line {
            animation: lens-sweep 2.2s ease-in-out infinite;
        }
    }

    @keyframes lens-sweep {
        0%, 100% { top: 10%; opacity: 0.9; }
        50% { top: 88%; opacity: 1; }
    }

    /* Dedicated status strip below viewfinder (zero text over bright camera feed) */
    .lens-status-bar {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 9px 14px;
        background: #f1f5f9;
        border-top: 1px solid #e2e8f0;
        border-bottom: 1px solid #e2e8f0;
        color: #0f172a;
        font-size: 0.78rem;
        font-weight: 600;
        text-align: center;
        line-height: 1.35;
        flex-shrink: 0;
    }

    .lens-status-dot {
        display: none;
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        background: #047857;
        flex-shrink: 0;
    }

    .lens-status-bar.is-live .lens-status-dot {
        display: inline-block;
    }

    .lens-overlay-chips {
        position: absolute;
        bottom: 10px;
        left: 10px;
        right: 10px;
        display: none;
        flex-wrap: wrap;
        gap: 6px;
        justify-content: center;
    }

    .lens-overlay-chips.is-visible {
        display: flex;
    }

    .lens-chip {
        background: rgba(15, 23, 42, 0.94);
        border: 1px solid #93c5fd;
        color: #ffffff;
        padding: 4px 10px;
        border-radius: 8px;
        font-size: 0.72rem;
        font-weight: 600;
    }

    .lens-chip strong {
        color: #93c5fd;
        margin-right: 4px;
    }

    .lens-fallback-box {
        display: none;
        position: absolute;
        inset: 0;
        background: #0f172a;
        padding: 20px;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        gap: 12px;
    }

    .lens-fallback-box.is-visible {
        display: flex;
    }

    .lens-fallback-box p {
        margin: 0;
        font-size: 0.82rem;
        color: #e2e8f0;
        max-width: 340px;
        line-height: 1.5;
    }

    .lens-fallback-box .lens-btn-primary {
        background: #1d4ed8;
        color: #ffffff;
    }

    .lens-fallback-box .lens-btn-primary:hover:not(:disabled) {
        background: #1e40af;
    }

    .lens-footer {
        padding: 14px 16px 16px;
        background: #ffffff;
        overflow-y: auto;
        flex: 1;
        min-height: 0;
    }

    .lens-note-group {
        margin-bottom: 12px;
    }

    .lens-note-group label {
        display: block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 5px;
    }

    .lens-note-group input {
        width: 100%;
        box-sizing: border-box;
        min-height: 44px;
        padding: 9px 12px;
        border-radius: 10px;
        border: 1px solid #64748b;
        background: #ffffff;
        color: #0f172a;
        font-size: 0.85rem;
        font-family: 'Plus Jakarta Sans', sans-serif;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .lens-note-group input::placeholder {
        color: #475569;
    }

    .lens-note-group input:focus {
        border-color: #0f172a;
        box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.14);
        outline: none;
    }

    .lens-btn-row {
        display: grid;
        grid-template-columns: 1fr 1.25fr 0.9fr;
        gap: 8px;
    }

    .lens-btn-secondary {
        min-height: 44px;
        padding: 9px 12px;
        border-radius: 10px;
        border: 1px solid #64748b;
        background: #ffffff;
        color: #334155;
        font-size: 0.78rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease;
    }

    .lens-btn-secondary:hover:not(:disabled) {
        background: #f1f5f9;
        border-color: #0f172a;
        color: #0f172a;
    }

    .lens-btn-secondary:active:not(:disabled) {
        background: #e2e8f0;
        transform: scale(0.98);
    }

    .lens-btn-secondary.is-auto-on {
        background: #047857;
        border-color: #047857;
        color: #ffffff;
    }

    .lens-btn-secondary.is-auto-on:hover:not(:disabled) {
        background: #065f46;
        border-color: #065f46;
        color: #ffffff;
    }

    .lens-btn-primary {
        min-height: 44px;
        padding: 9px 14px;
        border-radius: 10px;
        border: 1px solid transparent;
        background: #0f172a;
        color: #ffffff;
        font-size: 0.82rem;
        font-weight: 800;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: background-color 0.15s ease, transform 0.1s ease;
    }

    .lens-btn-primary:hover:not(:disabled) {
        background: #1e293b;
    }

    .lens-btn-primary:active:not(:disabled) {
        background: #020617;
        transform: scale(0.98);
    }

    .lens-btn-primary:disabled,
    .lens-btn-secondary:disabled,
    .lens-btn-confirm:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .lens-result-sheet {
        display: none;
        flex-direction: column;
        gap: 10px;
    }

    .lens-result-sheet.is-visible {
        display: flex;
    }

    .lens-result-summary {
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 12px;
        font-size: 0.82rem;
        color: #0f172a;
        line-height: 1.5;
    }

    .lens-result-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }

    .lens-result-actions .is-span-2 {
        grid-column: 1 / -1;
    }

    .lens-btn-confirm {
        min-height: 44px;
        padding: 10px 14px;
        border-radius: 10px;
        border: 1px solid transparent;
        background: #047857;
        color: #ffffff;
        font-size: 0.84rem;
        font-weight: 800;
        cursor: pointer;
        transition: background-color 0.15s ease, transform 0.1s ease;
    }

    .lens-btn-confirm:hover:not(:disabled) {
        background: #065f46;
    }

    .lens-btn-confirm:active:not(:disabled) {
        transform: scale(0.98);
    }

    @media (prefers-reduced-motion: reduce) {
        .lens-scan-line,
        .lens-icon-btn,
        .lens-btn-primary,
        .lens-btn-secondary,
        .lens-btn-confirm,
        .lens-grip-handle {
            animation: none !important;
            transition: none !important;
        }
    }
    @endif

    /* ===== RESPONSIVE ===== */
    @media (max-width: 640px) {
        #chatbot-panel {
            position: fixed;
            bottom: 84px;
            left: 12px;
            right: 12px;
            width: auto;
            max-width: calc(100vw - 24px);
            height: 480px;
            max-height: calc(100dvh - 105px);
            max-height: calc(100vh - 105px);
            border-radius: 18px;
            z-index: 10001;
            box-shadow: 0 16px 48px rgba(15, 23, 42, 0.35), 0 0 0 1px rgba(148, 163, 184, 0.2);
        }

        #chatbot-panel.is-positioned {
            bottom: auto !important;
            right: auto !important;
            width: calc(100vw - 24px) !important;
        }

        #chatbot-fab {
            width: 54px;
            height: 54px;
            bottom: 20px;
            right: 20px;
        }

        #chatbot-fab .chatbot-fab-mascot {
            width: 42px;
            height: 42px;
        }

        #chatbot-fab .chatbot-hy-bubble {
            font-size: 10.5px;
            padding: 5px 9px;
        }

        .chatbot-msg {
            max-width: 95%;
        }

        .chatbot-msg-bubble {
            font-size: 12px;
            padding: 7px 11px;
            line-height: 1.45;
            width: fit-content;
            max-width: 100%;
        }

        .chatbot-msg-avatar {
            width: 26px;
            height: 26px;
            font-size: 10px;
            border-radius: 7px;
        }

        .chatbot-welcome h4 {
            font-size: 12.5px;
        }

        .chatbot-welcome p {
            font-size: 11px;
        }

        .chatbot-quick-btn {
            font-size: 10.5px;
            padding: 5px 10px;
        }

        .chatbot-header {
            padding: 12px 14px;
        }

        .chatbot-avatar {
            width: 32px;
            height: 32px;
            border-radius: 10px;
        }

        .chatbot-header-info h3 {
            font-size: 12.5px;
        }

        .chatbot-input-wrapper input {
            font-size: 12px;
        }

        @if(auth()->check() && in_array(auth()->user()->role ?? 'mahasiswa', ['admin', 'ketua', 'bendahara'], true))
        .chatbot-attach-btn {
            width: 44px;
            height: 44px;
        }

        .chatbot-send-btn {
            width: 44px;
            height: 44px;
        }

        .chatbot-draft-grid {
            grid-template-columns: 1fr;
        }

        .chatbot-draft-confirm-btn,
        .chatbot-draft-cancel-btn {
            min-height: 44px;
        }

        #chatbot-lens-modal {
            padding: 10px;
        }

        .lens-shell {
            max-width: calc(100vw - 20px);
            max-height: calc(100dvh - 20px);
            border-radius: 14px;
        }

        .lens-topbar {
            padding: 10px 12px;
        }

        .lens-topbar-title p {
            font-size: 0.72rem;
        }

        .lens-stage {
            min-height: 185px;
            max-height: 36dvh;
        }

        .lens-status-bar {
            padding: 7px 12px;
            font-size: 0.74rem;
        }

        .lens-footer {
            padding: 10px 12px 12px;
        }

        .lens-note-group input {
            font-size: 16px;
        }

        .lens-btn-row {
            grid-template-columns: 1fr 1fr;
        }

        #lens-capture-btn {
            grid-column: 1 / -1;
            order: -1;
        }
        @endif
    }

    /* Tablet / Desktop-mode di HP */
    @media (min-width: 641px) and (max-width: 1024px) {
        #chatbot-panel {
            width: 380px;
            height: 500px;
            max-height: calc(100vh - 100px);
            max-height: calc(100dvh - 100px);
        }

        @if(auth()->check() && in_array(auth()->user()->role ?? 'mahasiswa', ['admin', 'ketua', 'bendahara'], true))
        #chatbot-lens-modal {
            padding: 16px;
        }

        .lens-shell {
            max-width: 500px;
            max-height: calc(100dvh - 32px);
        }

        .lens-stage {
            max-height: 44dvh;
        }
        @endif
    }
</style>

@if(auth()->check())
{{-- Floating Action Button (Bisa digeser / Draggable di semua perangkat) --}}
<button id="chatbot-fab" type="button" title="Klik untuk membuka AI Chatbot, atau geser (drag) untuk memindahkan posisi" aria-label="Buka Asisten Kelas AI">
    <span class="chatbot-hy-bubble" aria-hidden="true">HY!</span>
    <span class="chatbot-fab-mascot">
        <span class="chatbot-mascot-stage">
            <img src="{{ asset('images/chatbot-icon-base.webp') }}"
                 onerror="this.onerror=null;this.src='{{ asset('images/chatbot-icon-base.png') }}';"
                 alt="Asisten Kelas AI"
                 width="48"
                 height="48"
                 draggable="false">
            <svg class="chatbot-eyes-svg" viewBox="0 0 192 192" aria-hidden="true">
                <ellipse cx="70.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" />
                <g class="mascot-pupil-group">
                    <circle cx="70.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" />
                    <circle cx="67.0" cy="85.0" r="3.2" fill="#ffffff" />
                    <circle cx="74.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" />
                </g>
                <ellipse cx="120.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" />
                <g class="mascot-pupil-group">
                    <circle cx="120.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" />
                    <circle cx="117.0" cy="85.0" r="3.2" fill="#ffffff" />
                    <circle cx="124.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" />
                </g>
                <rect class="mascot-lid-top" x="58" y="77" width="25" height="25.5" rx="4" fill="#ffffff" />
                <rect class="mascot-lid-top" x="108" y="77" width="25" height="25.5" rx="4" fill="#ffffff" />
                <rect class="mascot-lid-bottom" x="58" y="95" width="25" height="8" rx="3" fill="#ffffff" />
                <rect class="mascot-lid-bottom" x="108" y="95" width="25" height="8" rx="3" fill="#ffffff" />
                <g class="mascot-closed-arcs">
                    <path d="M60.5 91.5 Q70.5 81.5 80.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" />
                    <path d="M110.5 91.5 Q120.5 81.5 130.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" />
                </g>
            </svg>
        </span>
    </span>
    <span class="chatbot-fab-badge" aria-hidden="true"></span>
</button>

{{-- Chat Panel --}}
<div id="chatbot-panel">
    {{-- Header (Bisa di-drag / digeser dengan mouse atau sentuhan jari) --}}
    <div class="chatbot-header" id="chatbot-header" title="Klik dan tahan untuk menggeser jendela popup">
        <div class="chatbot-drag-handle-bar">
            <span class="chatbot-drag-handle-pill" title="Pegang di sini untuk menggeser"></span>
        </div>
        <div class="chatbot-header-main">
            <div class="chatbot-header-left">
                <div class="chatbot-avatar">
                    <span class="chatbot-mascot-stage">
                        <img src="{{ asset('images/chatbot-icon-base.webp') }}"
                             onerror="this.onerror=null;this.src='{{ asset('images/chatbot-icon-base.png') }}';"
                             alt="Asisten Kelas AI"
                             width="32"
                             height="32"
                             draggable="false">
                        <svg class="chatbot-eyes-svg" viewBox="0 0 192 192" aria-hidden="true">
                            <ellipse cx="70.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" />
                            <g class="mascot-pupil-group">
                                <circle cx="70.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" />
                                <circle cx="67.0" cy="85.0" r="3.2" fill="#ffffff" />
                                <circle cx="74.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" />
                            </g>
                            <ellipse cx="120.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" />
                            <g class="mascot-pupil-group">
                                <circle cx="120.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" />
                                <circle cx="117.0" cy="85.0" r="3.2" fill="#ffffff" />
                                <circle cx="124.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" />
                            </g>
                            <rect class="mascot-lid-top" x="58" y="77" width="25" height="25.5" rx="4" fill="#ffffff" />
                            <rect class="mascot-lid-top" x="108" y="77" width="25" height="25.5" rx="4" fill="#ffffff" />
                            <rect class="mascot-lid-bottom" x="58" y="95" width="25" height="8" rx="3" fill="#ffffff" />
                            <rect class="mascot-lid-bottom" x="108" y="95" width="25" height="8" rx="3" fill="#ffffff" />
                            <g class="mascot-closed-arcs">
                                <path d="M60.5 91.5 Q70.5 81.5 80.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" />
                                <path d="M110.5 91.5 Q120.5 81.5 130.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" />
                            </g>
                        </svg>
                    </span>
                </div>
                <div class="chatbot-header-info">
                    <h3>Asisten Kelas AI</h3>
                    <p><span class="chatbot-online-dot"></span> Online · Informatika UPS</p>
                </div>
            </div>
            <div class="chatbot-header-actions">
                <button onclick="clearChatHistory()" title="Hapus Riwayat">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </button>
                <button onclick="toggleChatbot()" title="Tutup">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Messages --}}
    <div class="chatbot-messages" id="chatbot-messages">
        @php
            $activeClassSemester = \App\Services\AcademicService::getActiveSemester();
            $currentMonth = (int) now()->month;
            $currentYear = (int) now()->year;
            $activeWeek = min(4, (int) ceil(now()->day / 7));
            $duesRate = \App\Services\AcademicService::getDuesRatePerWeek();
            $namaBulan = \App\Services\AcademicService::getNamaBulan($currentMonth);

            $userName = auth()->user()->name ?? 'Pengguna';
            $nameParts = preg_split('/\s+/', trim($userName));
            $initials = '';
            if (count($nameParts) >= 2) {
                $initials = strtoupper(mb_substr($nameParts[0], 0, 1) . mb_substr($nameParts[1], 0, 1));
            } else {
                $initials = strtoupper(mb_substr($userName, 0, 2));
            }
            $userRole = auth()->user()->role ?? 'mahasiswa';
            $canUseDocTools = in_array($userRole, ['admin', 'ketua', 'bendahara'], true);
            $roleMap = [
                'admin' => 'Super Admin',
                'bendahara' => 'Bendahara',
                'ketua' => 'Ketua Kelas',
            ];
            $userRoleLabel = isset($roleMap[$userRole]) ? $roleMap[$userRole] : 'Mahasiswa';

            // Deteksi konteks halaman aktif untuk Context-Aware Quick Prompts
            $pageContext = 'dashboard';
            $pageTitle = 'Dashboard Kelas';
            $pageIcon = '📊';

            if (request()->routeIs('kas.*') || request()->is('kas*')) {
                $pageContext = 'kas';
                $pageTitle = 'Buku Kas Kelas';
                $pageIcon = '📖';
            } elseif (request()->routeIs('arsip.*') || request()->is('arsip*')) {
                $pageContext = 'arsip';
                $pageTitle = 'Arsip & Rekapitulasi Kas';
                $pageIcon = '📁';
            } elseif (request()->routeIs('admin.users*') || request()->is('admin/users*') || request()->is('admin*')) {
                $pageContext = 'admin_users';
                $pageTitle = 'Kelola Akun & Semester';
                $pageIcon = '⚙️';
            }
        @endphp

        {{-- Welcome Card --}}
        <div class="chatbot-welcome">
            <div class="chatbot-welcome-icon">
                <span class="chatbot-mascot-stage">
                    <img src="{{ asset('images/chatbot-icon-base.webp') }}"
                         onerror="this.onerror=null;this.src='{{ asset('images/chatbot-icon-base.png') }}';"
                         alt="Asisten Kelas AI"
                         width="44"
                         height="44"
                         draggable="false">
                    <svg class="chatbot-eyes-svg" viewBox="0 0 192 192" aria-hidden="true">
                        <ellipse cx="70.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" />
                        <g class="mascot-pupil-group">
                            <circle cx="70.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" />
                            <circle cx="67.0" cy="85.0" r="3.2" fill="#ffffff" />
                            <circle cx="74.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" />
                        </g>
                        <ellipse cx="120.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" />
                        <g class="mascot-pupil-group">
                            <circle cx="120.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" />
                            <circle cx="117.0" cy="85.0" r="3.2" fill="#ffffff" />
                            <circle cx="124.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" />
                        </g>
                        <rect class="mascot-lid-top" x="58" y="77" width="25" height="25.5" rx="4" fill="#ffffff" />
                        <rect class="mascot-lid-top" x="108" y="77" width="25" height="25.5" rx="4" fill="#ffffff" />
                        <rect class="mascot-lid-bottom" x="58" y="95" width="25" height="8" rx="3" fill="#ffffff" />
                        <rect class="mascot-lid-bottom" x="108" y="95" width="25" height="8" rx="3" fill="#ffffff" />
                        <g class="mascot-closed-arcs">
                            <path d="M60.5 91.5 Q70.5 81.5 80.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" />
                            <path d="M110.5 91.5 Q120.5 81.5 130.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" />
                        </g>
                    </svg>
                </span>
            </div>

            <!-- Identitas User Profil -->
            <div style="display:inline-flex; align-items:center; gap:8px; padding:4px 12px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:9999px; margin-bottom:6px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <span class="chatbot-msg-avatar chatbot-avatar-{{ $userRole }}" style="width:24px; height:24px; font-size:10px; border-radius:6px; box-shadow:none;">{{ $initials }}</span>
                <span style="font-size:11.5px; font-weight:700; color:#1e293b;">{{ $userName }}</span>
                <span class="chatbot-msg-tag chatbot-tag-{{ $userRole }}">{{ $userRoleLabel }}</span>
            </div>

            <h4>HY, {{ $userName }}!</h4>
            <div style="display:inline-flex; align-items:center; gap:6px; font-size:10.5px; color:#475569; background:#f1f5f9; padding:2px 10px; border-radius:12px; margin-top:3px; border:1px solid #e2e8f0;">
                <span>{{ $pageIcon }}</span>
                <span>Halaman: <strong class="text-slate-800">{{ $pageTitle }}</strong></span>
            </div>
            <p style="font-size:11px; color:#64748b; margin-top:4px;">Periode: <strong class="text-slate-800">{{ $namaBulan }} {{ $currentYear }}</strong> • Tarif: <strong class="text-slate-800">Rp {{ number_format($duesRate, 0, ',', '.') }} / minggu</strong></p>

            {{-- Context-Aware & Role-Based Quick Actions --}}
            <div class="chatbot-quick-actions" id="chatbot-context-quick-actions" style="margin-top: 12px;">
                @if($pageContext === 'kas')
                    {{-- 1. Halaman Buku Kas Kelas --}}
                    @if(in_array($userRole, ['admin', 'ketua']))
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan pesan pengingat tagihan kas untuk grup WA')">📢 Broadcast WA</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Siapa saja mahasiswa yang belum bayar uang kas bulan ini?')">⚠️ Rekap Nunggak</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan jejak audit aktivitas kas')">🔍 Jejak Audit</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Berapa saldo kas kelas saat ini dan berapa tarif kas per minggu?')">💰 Saldo & Tarif</button>
                    @elseif($userRole === 'bendahara')
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan pesan pengingat tagihan kas untuk grup WA')">📢 Broadcast WA</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Siapa saja mahasiswa yang belum bayar uang kas bulan ini?')">⚠️ Rekap Nunggak</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan jejak audit aktivitas kas')">🔍 Jejak Audit</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan daftar transaksi kas yang sudah dihapus')">♻️ Backup Terhapus</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Bagaimana format perintah chat untuk mencatat pemasukan dan pengeluaran kas?')">➕ Format Catat Kas</button>
                        <button type="button" class="chatbot-quick-btn" onclick="openChatbotLensModal()">Pindai Nota Kamera</button>
                        <button type="button" class="chatbot-quick-btn" onclick="triggerChatbotFilePicker()">Unggah Nota / Excel</button>
                    @else
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Apakah saya punya tunggakan iuran kas?')">🔍 Cek Kas Saya</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Berapa tarif iuran kas per minggu dan total saldo saat ini?')">💰 Tarif & Saldo</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Siapa bendahara kelas untuk pembayaran kas?')">👤 Bendahara Kelas</button>
                    @endif

                @elseif($pageContext === 'arsip')
                    {{-- 2. Halaman Arsip & Rekapitulasi Kas --}}
                    @if(in_array($userRole, ['admin', 'ketua']))
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan jejak audit aktivitas kas')">🔍 Jejak Audit</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Rangkum pemasukan, pengeluaran, dan saldo kas untuk semester aktif saat ini')">📈 Rekap Semester Ini</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Bandingkan saldo dan mutasi kas antar semester yang ada di arsip')">📊 Perbandingan Semester</button>
                    @elseif($userRole === 'bendahara')
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan jejak audit aktivitas kas')">🔍 Jejak Audit</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan daftar transaksi kas yang sudah dihapus')">♻️ Backup Terhapus</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Rangkum pemasukan, pengeluaran, dan saldo kas untuk semester aktif saat ini')">📈 Rekap Semester Ini</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Rincikan mutasi kas bulanan tahun berjalan dari data arsip')">📊 Mutasi Bulanan</button>
                    @else
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Rangkum pemasukan, pengeluaran, dan saldo kas untuk semester aktif saat ini')">📈 Rekap Semester Ini</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Berapa total pemasukan dan pengeluaran kas bulan ini?')">📅 Kas Bulan Ini</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Jelaskan fungsi dan ketentuan data pada halaman arsip kas ini')">ℹ️ Integritas Arsip</button>
                    @endif

                @elseif($pageContext === 'admin_users')
                    {{-- 3. Halaman Kelola Akun & Semester (Super Admin & Ketua Kelas) --}}
                    @if(in_array($userRole, ['admin', 'ketua']))
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan jejak audit aktivitas kas')">🔍 Jejak Audit</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Siapa saja mahasiswa dan pengurus di kelas ini?')">👥 Data Akun & Role</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Semester berapa yang sedang aktif saat ini dan bagaimana cara mengubahnya?')">🎓 Semester Aktif</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Bagaimana format perintah chat untuk menambahkan akun baru?')">➕ Tambah Akun</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Bagaimana format perintah chat untuk mengubah role akun mahasiswa?')">🔄 Ubah Role</button>
                        <button type="button" class="chatbot-quick-btn" onclick="openChatbotLensModal()">Pindai Daftar Mahasiswa</button>
                        <button type="button" class="chatbot-quick-btn" onclick="triggerChatbotFilePicker()">Impor Akun CSV / Excel</button>
                    @else
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Siapa saja mahasiswa dan pengurus di kelas ini?')">👥 Anggota Kelas</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Apakah saya punya tunggakan iuran kas?')">🔍 Cek Kas Saya</button>
                    @endif

                @else
                    {{-- 4. Halaman Dashboard Kelas --}}
                    @if(in_array($userRole, ['admin', 'ketua']))
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan pesan pengingat tagihan kas untuk grup WA')">📢 Broadcast WA</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Berapa saldo kas kelas saat ini?')">💰 Saldo Kas</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan jejak audit aktivitas kas')">🔍 Jejak Audit</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Berikan ringkasan lengkap kondisi kas, semester aktif, dan statistik kelas saat ini')">📊 Ringkasan Kelas</button>
                        <button type="button" class="chatbot-quick-btn" onclick="openChatbotLensModal()">Pindai Daftar Mahasiswa</button>
                        <button type="button" class="chatbot-quick-btn" onclick="triggerChatbotFilePicker()">Impor Akun CSV / Excel</button>
                    @elseif($userRole === 'bendahara')
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan pesan pengingat tagihan kas untuk grup WA')">📢 Broadcast WA</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Berapa saldo kas kelas saat ini?')">💰 Saldo Kas</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan jejak audit aktivitas kas')">🔍 Jejak Audit</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Tampilkan daftar transaksi kas yang sudah dihapus')">♻️ Backup Terhapus</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Lihat riwayat transaksi kas terakhir')">📋 Riwayat Kas</button>
                        <button type="button" class="chatbot-quick-btn" onclick="openChatbotLensModal()">Pindai Nota Kamera</button>
                        <button type="button" class="chatbot-quick-btn" onclick="triggerChatbotFilePicker()">Unggah Nota / Excel</button>
                    @else
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Berapa saldo kas kelas saat ini?')">💰 Saldo Kas</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Buatkan rekap kas dalam excel')">📥 Rekap Excel</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Simulasi anggaran kas kelas')">💡 Simulasi Anggaran</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Apakah saya punya tunggakan iuran kas?')">🔍 Cek Kas Saya</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Siapa saja mahasiswa dan pengurus di kelas ini?')">👥 Anggota Kelas</button>
                        <button class="chatbot-quick-btn" onclick="sendQuickMessage('Jelaskan fitur-fitur web ini dan panduan penggunaannya')">📖 Panduan Web</button>
                    @endif
                @endif
            </div>
        </div>
    </div>

    @if($canUseDocTools)
    <div id="chatbot-drop-overlay" class="chatbot-drop-overlay" aria-hidden="true">
        <div class="chatbot-drop-box">
            <strong>Lepas berkas di sini</strong>
            <span>Foto nota (JPG/PNG/WEBP), PDF, CSV, atau XLSX (maks 4 MB)</span>
        </div>
    </div>
    @endif

    {{-- Input Area --}}
    <div class="chatbot-input-area">
        @if($canUseDocTools)
        <div id="chatbot-file-staging" class="chatbot-file-staging" role="status" aria-live="polite">
            <div class="chatbot-file-staging-meta">
                <img id="chatbot-staging-thumb" class="chatbot-file-staging-thumb" src="" alt="Pratinjau berkas terpilih" width="36" height="36" style="display:none;">
                <div id="chatbot-staging-icon" class="chatbot-file-staging-icon" aria-hidden="true">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                </div>
                <div style="min-width:0; flex:1;">
                    <div id="chatbot-staging-name" class="chatbot-file-staging-name"></div>
                    <div id="chatbot-staging-sub" class="chatbot-file-staging-sub"></div>
                </div>
            </div>
            <button type="button" class="chatbot-file-remove-btn" onclick="clearStagedChatbotFile()" aria-label="Hapus berkas terlampir" title="Hapus berkas terlampir">
                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <input type="file"
               id="chatbot-file-input"
               class="sr-only"
               style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0,0,0,0);"
               accept=".jpg,.jpeg,.png,.webp,.pdf,.csv,.xlsx,image/jpeg,image/png,image/webp,application/pdf,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
               onchange="handleChatbotFileSelected(this)">
        @endif
        <div class="chatbot-input-wrapper {{ $canUseDocTools ? 'has-doc-tools' : '' }}">
            @if($canUseDocTools)
            <button type="button"
                    id="chatbot-upload-btn"
                    class="chatbot-attach-btn"
                    onclick="triggerChatbotFilePicker()"
                    aria-label="Unggah berkas (Foto, PDF, CSV, XLSX)"
                    title="Unggah berkas (Foto, PDF, CSV, XLSX)">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
                </svg>
            </button>
            <button type="button"
                    id="chatbot-lens-btn"
                    class="chatbot-attach-btn is-lens-btn"
                    onclick="openChatbotLensModal()"
                    aria-label="Pindai dokumen dengan kamera langsung"
                    title="Pindai dokumen langsung dengan kamera">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V6a2 2 0 012-2h2M4 16v2a2 2 0 002 2h2m8-16h2a2 2 0 012 2v2m-4 12h2a2 2 0 002-2v-2M9 12a3 3 0 106 0 3 3 0 00-6 0z"/>
                </svg>
            </button>
            @endif
            <input type="text" id="chatbot-input" placeholder="{{ $canUseDocTools ? 'Ketik pesan atau catatan berkas...' : 'Ketik pertanyaan seputar kas atau kelas...' }}" autocomplete="off"
                   onkeydown="if(event.key==='Enter' && !event.shiftKey){event.preventDefault();sendChatMessage();}">
            <button type="button" class="chatbot-send-btn" id="chatbot-send-btn" onclick="sendChatMessage()" aria-label="Kirim pesan" title="Kirim">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                </svg>
            </button>
        </div>
    </div>
</div>

@if($canUseDocTools)
{{-- Modal Pemindai Kamera Dokumen Langsung (Draggable mouse, touch & keyboard) --}}
<div id="chatbot-lens-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="chatbot-lens-title"
     onclick="if(event.target===this){closeChatbotLensModal();}">
    <div id="lens-dialog-shell" class="lens-shell" onclick="event.stopPropagation()">
        <div id="lens-drag-header"
             class="lens-topbar"
             data-lens-drag-handle
             title="Tahan dan geser untuk memindahkan posisi, klik ganda untuk reset ke tengah">
            <div class="lens-drag-lead">
                <button type="button"
                        id="lens-grip-btn"
                        class="lens-grip-handle"
                        aria-label="Geser posisi popup kamera dengan mouse, sentuhan, atau tombol panah; tekan 0 untuk reset ke tengah"
                        title="Geser popup kamera (panah atau drag; tekan 0 untuk reset)">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                        <circle cx="5.5" cy="3.5" r="1.25"/><circle cx="10.5" cy="3.5" r="1.25"/>
                        <circle cx="5.5" cy="8" r="1.25"/><circle cx="10.5" cy="8" r="1.25"/>
                        <circle cx="5.5" cy="12.5" r="1.25"/><circle cx="10.5" cy="12.5" r="1.25"/>
                    </svg>
                </button>
                <div class="lens-topbar-title">
                    <h4 id="chatbot-lens-title">Pemindai Kamera Langsung</h4>
                    <p>{{ $userRole === 'bendahara' ? 'Arahkan ke nota belanja, bukti transfer, atau daftar iuran' : 'Arahkan ke daftar nama dan NPM mahasiswa' }}</p>
                </div>
            </div>
            <div class="lens-topbar-actions">
                <button type="button" id="lens-flip-btn" class="lens-icon-btn" onclick="switchLensCamera()" aria-label="Ganti kamera depan atau belakang" title="Ganti Kamera">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                </button>
                <button type="button" id="lens-torch-btn" class="lens-icon-btn" onclick="toggleLensTorch()" aria-label="Nyalakan atau matikan lampu flash" title="Lampu Flash" style="display:none;">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                </button>
                <button type="button" id="lens-close-btn" class="lens-icon-btn" onclick="closeChatbotLensModal()" aria-label="Tutup pemindai kamera" title="Tutup (Esc)">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        <div class="lens-stage">
            <video id="lens-video" autoplay playsinline muted width="640" height="480"></video>
            <img id="lens-frozen-img" src="" alt="Hasil tangkapan dokumen kamera" width="640" height="480">
            <canvas id="lens-capture-canvas" width="1280" height="960" style="display:none;"></canvas>
            <canvas id="lens-motion-canvas" width="64" height="48" style="display:none;"></canvas>

            <div id="lens-reticle" class="lens-reticle" aria-hidden="true">
                <span class="lens-corner tl"></span>
                <span class="lens-corner tr"></span>
                <span class="lens-corner bl"></span>
                <span class="lens-corner br"></span>
                <span class="lens-scan-line"></span>
            </div>

            <div id="lens-overlay-chips" class="lens-overlay-chips"></div>

            <div id="lens-fallback-box" class="lens-fallback-box">
                <p id="lens-fallback-text">Kamera belum tersedia pada perangkat atau izin kamera ditolak. Anda tetap dapat memilih foto nota atau berkas langsung dari penyimpanan.</p>
                <button type="button" class="lens-btn-primary" onclick="pickFileFromLensFallback()">Pilih Foto atau Berkas</button>
            </div>
        </div>

        <div id="lens-status-bar" class="lens-status-bar" role="status" aria-live="polite">
            <span class="lens-status-dot" aria-hidden="true"></span>
            <span id="lens-status-text">Menyiapkan kamera...</span>
        </div>

        <div class="lens-footer">
            <div id="lens-live-controls">
                <div class="lens-note-group">
                    <label for="lens-note-input">Catatan tambahan (opsional)</label>
                    <input type="text" id="lens-note-input" maxlength="300" placeholder="{{ $userRole === 'bendahara' ? 'Contoh: iuran minggu 1 dan 2, atau belanja ATK' : 'Contoh: daftar mahasiswa semester 3' }}">
                </div>
                <div class="lens-btn-row">
                    <button type="button" id="lens-auto-btn" class="lens-btn-secondary" aria-pressed="false" onclick="toggleLensAutoScan()">
                        Pindai Otomatis
                    </button>
                    <button type="button" id="lens-capture-btn" class="lens-btn-primary" onclick="captureLensManual()">
                        Jepret &amp; Baca
                    </button>
                    <button type="button" id="lens-gallery-btn" class="lens-btn-secondary" onclick="pickFileFromLensFallback()">
                        Galeri
                    </button>
                </div>
            </div>

            <div id="lens-result-sheet" class="lens-result-sheet">
                <div id="lens-result-summary" class="lens-result-summary"></div>
                <div id="lens-result-warnings" class="chatbot-draft-alert" style="display:none; margin:0;"></div>
                <div class="lens-result-actions">
                    <button type="button" id="lens-quick-confirm-btn" class="lens-btn-confirm is-span-2" onclick="confirmLensDraftDirectly()">
                        Konfirmasi &amp; Simpan ke Database
                    </button>
                    <button type="button" id="lens-send-chat-btn" class="lens-btn-secondary" onclick="moveLensDraftToChat()">
                        Edit Rincian di Chat
                    </button>
                    <button type="button" id="lens-rescan-btn" class="lens-btn-secondary" onclick="resumeLensScanning(true)">
                        Pindai Ulang
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Modal Lightbox In-App Pratinjau Gambar / Foto Tanpa Membuka Tab Baru --}}
<div id="chatbot-image-modal" style="display:none; position:fixed; inset:0; z-index:999999; background:rgba(15, 23, 42, 0.85); backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px); align-items:center; justify-content:center; padding:16px;" onclick="closeChatbotImageModal(event)">
    <div style="position:relative; max-width:92vw; max-height:92vh; display:flex; flex-direction:column; align-items:center; background:#1e293b; border-radius:16px; border:1px solid rgba(255,255,255,0.15); box-shadow:0 25px 50px -12px rgba(0,0,0,0.7); overflow:hidden;" onclick="event.stopPropagation()">
        <!-- Header Modal -->
        <div data-modal-drag-handle title="Tahan dan geser untuk memindahkan posisi" style="width:100%; display:flex; align-items:center; justify-content:space-between; padding:10px 16px; background:#0f172a; border-bottom:1px solid rgba(255,255,255,0.1);">
            <div style="display:flex; align-items:center; gap:8px; color:#f8fafc; font-size:12.5px; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:80vw;">
                <span>🖼️</span>
                <span id="chatbot-image-modal-caption">Pratinjau Foto Berkas</span>
            </div>
            <button type="button" onclick="closeChatbotImageModal()" style="background:rgba(255,255,255,0.1); border:none; color:#f8fafc; width:28px; height:28px; border-radius:8px; display:flex; align-items:center; justify-content:center; cursor:pointer; font-size:15px; font-weight:bold; transition:all 0.2s; margin-left:12px; flex-shrink:0;" onmouseover="this.style.background='rgba(239,68,68,0.8)'" onmouseout="this.style.background='rgba(255,255,255,0.1)'" title="Tutup (Esc)">✕</button>
        </div>
        <!-- Konten Gambar -->
        <div style="padding:10px; display:flex; align-items:center; justify-content:center; overflow:auto; max-height:calc(92vh - 54px); background:#020617;">
            <img id="chatbot-image-modal-img" src="" alt="Pratinjau Foto Berkas" style="max-width:88vw; max-height:calc(88vh - 60px); object-fit:contain; border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,0.5);">
        </div>
    </div>
</div>

<script>
    const CHATBOT_CHAT_URL = "{{ route('chatbot.chat') }}";
    const CHATBOT_CLEAR_URL = "{{ route('chatbot.clear') }}";
    const CHATBOT_CAN_USE_DOCS = {{ $canUseDocTools ? 'true' : 'false' }};
    @if($canUseDocTools)
    const CHATBOT_UPLOAD_URL = "{{ route('chatbot.upload') }}";
    const CHATBOT_LENS_URL = "{{ route('chatbot.lensScan') }}";
    const CHATBOT_DRAFT_CONFIRM_BASE = "{{ url('/chatbot/draft') }}";
    @endif
    const CHATBOT_AVATAR_URL = "{{ asset('images/chatbot-icon.webp') }}";
    const CHATBOT_AVATAR_FALLBACK = "{{ asset('images/chatbot-icon.png') }}";
    const CHATBOT_AVATAR_BASE_URL = "{{ asset('images/chatbot-icon-base.webp') }}";
    const CHATBOT_AVATAR_BASE_FALLBACK = "{{ asset('images/chatbot-icon-base.png') }}";
    const CHATBOT_AVATAR_IMG_SM = `<img src="${CHATBOT_AVATAR_URL}" onerror="this.onerror=null;this.src='${CHATBOT_AVATAR_FALLBACK}';" alt="Asisten AI" width="26" height="26" draggable="false">`;
    const CHATBOT_AVATAR_IMG_MD = `<span class="chatbot-mascot-stage"><img src="${CHATBOT_AVATAR_BASE_URL}" onerror="this.onerror=null;this.src='${CHATBOT_AVATAR_BASE_FALLBACK}';" alt="Asisten AI" width="44" height="44" draggable="false"><svg class="chatbot-eyes-svg" viewBox="0 0 192 192" aria-hidden="true"><ellipse cx="70.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" /><g class="mascot-pupil-group"><circle cx="70.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" /><circle cx="67.0" cy="85.0" r="3.2" fill="#ffffff" /><circle cx="74.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" /></g><ellipse cx="120.5" cy="89.5" rx="10.2" ry="11.2" fill="#3143da" /><g class="mascot-pupil-group"><circle cx="120.8" cy="90.0" r="4.8" fill="#1b2691" opacity="0.65" /><circle cx="117.0" cy="85.0" r="3.2" fill="#ffffff" /><circle cx="124.0" cy="93.2" r="1.4" fill="#ffffff" opacity="0.85" /></g><rect class="mascot-lid-top" x="58" y="77" width="25" height="25.5" rx="4" fill="#ffffff" /><rect class="mascot-lid-top" x="108" y="77" width="25" height="25.5" rx="4" fill="#ffffff" /><rect class="mascot-lid-bottom" x="58" y="95" width="25" height="8" rx="3" fill="#ffffff" /><rect class="mascot-lid-bottom" x="108" y="95" width="25" height="8" rx="3" fill="#ffffff" /><g class="mascot-closed-arcs"><path d="M60.5 91.5 Q70.5 81.5 80.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" /><path d="M110.5 91.5 Q120.5 81.5 130.5 91.5" fill="none" stroke="#3143da" stroke-width="5.2" stroke-linecap="round" /></g></svg></span>`;
    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || "{{ csrf_token() }}";
    }
    const CURRENT_USER_NAME = @json($userName);
    const CURRENT_USER_INITIALS = @json($initials);
    const CURRENT_USER_ROLE = @json($userRole);
    const CURRENT_USER_ROLE_LABEL = @json($userRoleLabel);
    const CURRENT_DUES_RATE = {{ $duesRate }};
    let chatbotIsOpen = false;
    let chatbotIsSending = false;
    let chatMessagesHistory = [];

    function isManualPageRefresh() {
        // Jika reload dipicu oleh sinkronisasi otomatis aksi chatbot, jangan anggap sebagai refresh manual
        if (sessionStorage.getItem('chatbot_keep_open_after_sync') === 'true') {
            return false;
        }

        try {
            const navEntries = performance.getEntriesByType && performance.getEntriesByType('navigation');
            if (navEntries && navEntries.length > 0) {
                return navEntries[0].type === 'reload';
            }
        } catch (e) {}

        try {
            if (window.performance && window.performance.navigation) {
                return window.performance.navigation.type === 1; // TYPE_RELOAD
            }
        } catch (e) {}

        return false;
    }

    function saveChatHistoryToStorage() {
        try {
            const toSave = chatMessagesHistory.slice(-50);
            sessionStorage.setItem('ups_chatbot_active_messages', JSON.stringify(toSave));
        } catch (e) {}
    }

    function openChatbotPanel(focusInput = true) {
        const panel = document.getElementById('chatbot-panel');
        const fab = document.getElementById('chatbot-fab');
        if (!panel || !fab) return;
        chatbotIsOpen = true;
        if (typeof window.restoreChatbotPanelPosition === 'function') {
            window.restoreChatbotPanelPosition();
        }
        panel.classList.add('chatbot-open');
        fab.classList.add('chatbot-fab-hidden');
        sessionStorage.setItem('ups_chatbot_is_open', 'true');
        if (focusInput) {
            setTimeout(() => {
                const inp = document.getElementById('chatbot-input');
                if (inp) inp.focus();
            }, 300);
        }
    }

    function closeChatbotPanel() {
        const panel = document.getElementById('chatbot-panel');
        const fab = document.getElementById('chatbot-fab');
        if (!panel || !fab) return;
        chatbotIsOpen = false;
        panel.classList.remove('chatbot-open');
        fab.classList.remove('chatbot-fab-hidden');
        sessionStorage.setItem('ups_chatbot_is_open', 'false');
    }

    function toggleChatbot(focusInput = true) {
        if (chatbotIsOpen) {
            closeChatbotPanel();
        } else {
            openChatbotPanel(focusInput);
        }
    }

    function isSafeImageModalUrl(url) {
        if (typeof url !== 'string') return false;
        const trimmed = url.trim();
        if (!trimmed || /[\x00-\x1F\x7F\s<>"]/.test(trimmed)) return false;
        return /^\/(?!\/)/.test(trimmed)
            || /^https?:\/\//i.test(trimmed)
            || /^blob:/i.test(trimmed)
            || /^data:image\/(?:jpeg|jpg|png|webp);base64,[a-z0-9+/=]+$/i.test(trimmed);
    }

    function isSafeChatLinkUrl(url) {
        if (typeof url !== 'string') return false;
        const trimmed = url.trim();
        if (!trimmed || /[\x00-\x1F\x7F\s<>"'`]/.test(trimmed)) return false;
        return /^\/(?!\/)/.test(trimmed) || /^https?:\/\//i.test(trimmed);
    }

    // Modal lightbox gambar bukti transaksi
    window.openChatbotImageModal = function(src, caption) {
        if (!isSafeImageModalUrl(src)) return;
        const modal = document.getElementById('chatbot-image-modal');
        const img = document.getElementById('chatbot-image-modal-img');
        const cap = document.getElementById('chatbot-image-modal-caption');
        if (!modal || !img) return;
        img.src = src.trim();
        if (cap) {
            cap.textContent = caption || 'Pratinjau Foto Berkas';
        }
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    };

    window.closeChatbotImageModal = function(event) {
        if (event && event.target && event.target.id !== 'chatbot-image-modal' && event.target.tagName !== 'BUTTON') {
            return;
        }
        const modal = document.getElementById('chatbot-image-modal');
        const img = document.getElementById('chatbot-image-modal-img');
        if (!modal) return;
        modal.style.display = 'none';
        if (img) img.src = '';
        document.body.style.overflow = '';
    };

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('chatbot-image-modal');
            if (modal && modal.style.display === 'flex') {
                closeChatbotImageModal();
            }
        }
    });

    function loadChatHistoryFromStorage() {
        // KECUALI DI REFRESH: Jika halaman di-refresh (F5 / reload browser), reset chatbot!
        if (isManualPageRefresh()) {
            sessionStorage.removeItem('ups_chatbot_active_messages');
            sessionStorage.removeItem('ups_chatbot_is_open');
            chatMessagesHistory = [];
            try {
                fetch(CHATBOT_CLEAR_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'Accept': 'application/json',
                    },
                }).catch(() => {});
            } catch (e) {}
            return;
        }

        // JIKA PINDAH MENU / NAVIGASI: Pulihkan riwayat obrolan agar tidak ter-reset
        try {
            const saved = sessionStorage.getItem('ups_chatbot_active_messages');
            if (saved) {
                const parsed = JSON.parse(saved);
                if (Array.isArray(parsed) && parsed.length > 0) {
                    chatMessagesHistory = parsed;
                    parsed.forEach(item => {
                        if (item.type === 'user') {
                            renderUserMessageDom(item.text, item.time, item.senderName, item.senderInitials, item.senderRole, item.senderRoleLabel, item.imgUrl);
                        } else if (item.type === 'ai') {
                            renderAiMessageDom(item.text, item.isConfirmation, item.time);
                        }
                    });
                    scrollToBottom();
                }
            }
        } catch (e) {
            chatMessagesHistory = [];
        }

        // Pulihkan status buka/tutup chatbot saat berpindah menu
        const wasOpen = sessionStorage.getItem('ups_chatbot_is_open') === 'true' || sessionStorage.getItem('chatbot_keep_open_after_sync') === 'true';
        if (wasOpen && !chatbotIsOpen) {
            openChatbotPanel(false);
        }
        if (sessionStorage.getItem('chatbot_keep_open_after_sync') === 'true') {
            sessionStorage.removeItem('chatbot_keep_open_after_sync');
        }
    }

    function scrollToBottom() {
        const container = document.getElementById('chatbot-messages');
        if (!container) return;
        setTimeout(() => {
            container.scrollTop = container.scrollHeight;
        }, 50);
    }

    function getTimeString() {
        const now = new Date();
        return String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
    }

    function renderUserMessageDom(text, timeStr, name, initials, role, roleLabel) {
        const container = document.getElementById('chatbot-messages');
        if (!container) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'chatbot-msg chatbot-msg-user';

        let cleanUserText = (text || '').trim();
        let textHtml = cleanUserText ? `<div style="white-space:pre-wrap; word-break:break-word;">${escapeHtml(cleanUserText)}</div>` : '';

        wrapper.innerHTML = `
            <div class="chatbot-msg-avatar chatbot-avatar-${role || CURRENT_USER_ROLE}" title="${escapeHtml(name || CURRENT_USER_NAME)} (${roleLabel || CURRENT_USER_ROLE_LABEL})">
                ${initials || CURRENT_USER_INITIALS}
            </div>
            <div style="max-width: 84%; display: flex; flex-direction: column; align-items: flex-end;">
                <div class="chatbot-msg-meta">
                    <span class="chatbot-msg-name">${escapeHtml(name || CURRENT_USER_NAME)}</span>
                    <span class="chatbot-msg-tag chatbot-tag-${role || CURRENT_USER_ROLE}">${roleLabel || CURRENT_USER_ROLE_LABEL}</span>
                </div>
                <div class="chatbot-msg-bubble">${textHtml}</div>
                <span class="chatbot-msg-time">${timeStr || getTimeString()}</span>
            </div>
        `;
        container.appendChild(wrapper);
    }

    function addUserMessage(text) {
        const timeStr = getTimeString();
        renderUserMessageDom(text, timeStr, CURRENT_USER_NAME, CURRENT_USER_INITIALS, CURRENT_USER_ROLE, CURRENT_USER_ROLE_LABEL);
        chatMessagesHistory.push({
            type: 'user',
            text: text,
            time: timeStr,
            senderName: CURRENT_USER_NAME,
            senderInitials: CURRENT_USER_INITIALS,
            senderRole: CURRENT_USER_ROLE,
            senderRoleLabel: CURRENT_USER_ROLE_LABEL
        });
        saveChatHistoryToStorage();
        scrollToBottom();
    }

    function renderAiMessageDom(text, isConfirmation = false, timeStr = null) {
        const container = document.getElementById('chatbot-messages');
        if (!container) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'chatbot-msg chatbot-msg-ai';

        let confirmHtml = '';
        if (isConfirmation) {
            confirmHtml = `
                <div class="chatbot-confirm-actions" style="margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" onclick="handleConfirmationAction(this, 'Ya, konfirmasi')" 
                            style="background:#10b981; color:#fff; border:none; padding:6px 12px; border-radius:8px; font-size:11.5px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:5px; box-shadow:0 2px 6px rgba(16,185,129,0.3); transition:all 0.2s;"
                            onmouseover="if(!this.disabled)this.style.background='#059669'" onmouseout="if(!this.disabled)this.style.background='#10b981'">
                        ✓ Ya, Konfirmasi
                    </button>
                    <button type="button" onclick="handleConfirmationAction(this, 'Batal')" 
                            style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; padding:6px 12px; border-radius:8px; font-size:11.5px; font-weight:600; cursor:pointer; transition:all 0.2s;"
                            onmouseover="if(!this.disabled)this.style.background='#e2e8f0'" onmouseout="if(!this.disabled)this.style.background='#f1f5f9'">
                        ✕ Batal
                    </button>
                </div>
            `;
        }

        let copyWaHtml = '';
        if (text && (text.includes('PENGINGAT IURAN KAS') || text.includes('Daftar Mahasiswa Menunggak') || text.includes('Belum Melunasi') || text.includes('INFORMASI IURAN KAS'))) {
            const waMsgId = 'wa_msg_' + Date.now() + '_' + Math.floor(Math.random() * 10000);
            window._waBroadcastStore = window._waBroadcastStore || {};
            window._waBroadcastStore[waMsgId] = text;
            copyWaHtml = `
                <div style="margin-top: 10px; padding-top: 8px; border-top: 1px dashed #cbd5e1; display: flex; align-items: center; justify-content: flex-end;">
                    <button type="button" class="chatbot-copy-wa-btn" onclick="copyWaBroadcast(this, '${waMsgId}')" title="Salin pesan untuk WhatsApp">
                        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                        </svg>
                        <span>Salin Pesan WA</span>
                    </button>
                </div>
            `;
        }

        wrapper.innerHTML = `
            <div class="chatbot-msg-avatar" title="Asisten AI Kelas Informatika">
                ${CHATBOT_AVATAR_IMG_SM}
            </div>
            <div style="max-width: 84%; display: flex; flex-direction: column; align-items: flex-start;">
                <div class="chatbot-msg-meta">
                    <span class="chatbot-msg-name">Asisten AI Kelas</span>
                    <span class="chatbot-msg-tag chatbot-tag-ai">Smart Bot</span>
                </div>
                <div class="chatbot-msg-bubble">${formatAiResponse(text)}${copyWaHtml}${confirmHtml}</div>
                <span class="chatbot-msg-time">${timeStr || getTimeString()}</span>
            </div>
        `;
        container.appendChild(wrapper);
    }

    function copyWaBroadcast(btn, id) {
        const text = (window._waBroadcastStore && window._waBroadcastStore[id]) ? window._waBroadcastStore[id] : '';
        if (!text) return;

        function showSuccess() {
            const originalContent = btn.innerHTML;
            btn.innerHTML = `
                <svg width="14" height="14" fill="none" stroke="#16a34a" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                </svg>
                <span style="color:#15803d; font-weight:700;">✓ Pesan Disalin!</span>
            `;
            btn.style.borderColor = '#4ade80';
            btn.style.backgroundColor = '#dcfce7';
            setTimeout(() => {
                btn.innerHTML = originalContent;
                btn.style.borderColor = '';
                btn.style.backgroundColor = '';
            }, 2500);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(showSuccess).catch(() => {
                fallbackCopyText(text, showSuccess);
            });
        } else {
            fallbackCopyText(text, showSuccess);
        }
    }

    function fallbackCopyText(text, successCb) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            if (successCb) successCb();
        } catch (e) {
            alert('Silakan salin teks secara manual.');
        }
        document.body.removeChild(ta);
    }

    function addAiMessage(text, isConfirmation = false) {
        const timeStr = getTimeString();
        renderAiMessageDom(text, isConfirmation, timeStr);
        chatMessagesHistory.push({
            type: 'ai',
            text: text,
            isConfirmation: Boolean(isConfirmation),
            time: timeStr
        });
        saveChatHistoryToStorage();
        scrollToBottom();
    }

    function showTypingIndicator() {
        const container = document.getElementById('chatbot-messages');
        const typing = document.createElement('div');
        typing.className = 'chatbot-msg chatbot-msg-ai';
        typing.id = 'chatbot-typing-indicator';
        typing.innerHTML = `
            <div class="chatbot-msg-avatar" title="Asisten AI Kelas">${CHATBOT_AVATAR_IMG_SM}</div>
            <div style="max-width: 82%;">
                <div class="chatbot-msg-meta">
                    <span class="chatbot-msg-name">Asisten AI Kelas</span>
                    <span class="chatbot-msg-tag chatbot-tag-ai">Mengetik...</span>
                </div>
                <div class="chatbot-typing-dots">
                    <span></span><span></span><span></span>
                </div>
            </div>
        `;
        container.appendChild(typing);
        scrollToBottom();
    }

    function removeTypingIndicator() {
        const el = document.getElementById('chatbot-typing-indicator');
        if (el) el.remove();
    }

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function cleanMarkdownTables(rawText) {
        if (!rawText || rawText.indexOf('|') === -1) return rawText;

        const lines = rawText.split('\n');
        let result = [];
        let inTable = false;
        let headers = [];

        for (let i = 0; i < lines.length; i++) {
            let line = lines[i].trim();
            if (line.startsWith('|') && line.endsWith('|')) {
                let cells = line.split('|').map(c => c.trim()).filter((_, idx, arr) => idx > 0 && idx < arr.length - 1);
                // Check if divider row: |---|---|
                if (cells.every(c => /^[-:\s]+$/.test(c))) {
                    inTable = true;
                    continue;
                }
                if (!inTable) {
                    headers = cells;
                    inTable = true;
                } else {
                    let formattedParts = [];
                    for (let j = 0; j < cells.length; j++) {
                        let cVal = cells[j].replace(/<\s*br\s*\/?>/gi, ' · ').trim();
                        if (!cVal) continue;
                        if (j === 0) {
                            formattedParts.push('**' + cVal + '**');
                        } else if (headers[j]) {
                            formattedParts.push(headers[j] + ': ' + cVal);
                        } else {
                            formattedParts.push(cVal);
                        }
                    }
                    if (formattedParts.length > 0) {
                        result.push('• ' + formattedParts.join(' • '));
                    }
                }
            } else {
                inTable = false;
                result.push(lines[i]);
            }
        }
        return result.join('\n');
    }

    function formatAiResponse(text) {
        if (!text) return '';

        // 0. Bersihkan spasi kosong & baris baru berlebih di awal/akhir
        let cleanText = text.trim();

        // 1. Bersihkan tabel markdown (simbol pipa |) ke format teks/bullet yang rapi
        cleanText = cleanMarkdownTables(cleanText);

        // 2. Normalisasi tag HTML mentah seperti <br> atau <br/>
        cleanText = cleanText.replace(/<\s*br\s*\/?>/gi, '\n');

        // 3. Bersihkan garis horizontal --- atau ===
        cleanText = cleanText.replace(/^[ \t]*[-=_]{3,}[ \t]*$/gm, '');

        // 4. Ubah heading markdown ### atau ## menjadi teks tebal biasa
        cleanText = cleanText.replace(/^#{1,6}\s*(.+)$/gm, '**$1**');

        // Batasi rentetan baris baru beruntun (maksimal 2 baris baru)
        cleanText = cleanText.replace(/\n{3,}/g, '\n\n');

        // 5. Escape HTML agar aman
        let html = escapeHtml(cleanText);

        // 6. Bold: **text** atau __text__
        html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        html = html.replace(/__(.*?)__/g, '<strong>$1</strong>');

        // 7. Italic: *text* atau _text_
        html = html.replace(/(?<!\*)\*(?!\*)(.*?)(?<!\*)\*(?!\*)/g, '<em>$1</em>');

        // 8. Inline code: `text`
        html = html.replace(/`(.*?)`/g, '<code>$1</code>');

        // 8.5. Markdown Links & Download Buttons: [text](url) dengan whitelist skema URL aman
        html = html.replace(/\[([^\]]+)\]\(([^)]+)\)/g, function(match, linkText, linkUrl) {
            const decodedUrl = linkUrl
                .replace(/&amp;/g, '&')
                .replace(/&quot;/g, '"')
                .replace(/&#39;/g, "'")
                .trim();
            if (!isSafeChatLinkUrl(decodedUrl)) {
                return linkText;
            }
            const safeHref = escapeHtml(decodedUrl);
            if (decodedUrl.indexOf('export-excel') !== -1 || decodedUrl.indexOf('export') !== -1 || decodedUrl.indexOf('backup-database') !== -1) {
                return `<a href="${safeHref}" target="_blank" rel="noopener noreferrer" class="chatbot-excel-download-btn"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg> ${linkText}</a>`;
            }
            return `<a href="${safeHref}" target="_blank" rel="noopener noreferrer" style="color:#2563eb; text-decoration:underline; font-weight:600;">${linkText}</a>`;
        });

        // 9. Unordered lists: baris diawali - atau •
        html = html.replace(/^[-•]\s+(.+)/gm, '<li>$1</li>');
        html = html.replace(/(<li>.*<\/li>\n?)+/g, '<ul style="margin:4px 0; padding-left:18px;">$&</ul>');

        // 10. Numbered lists: baris diawali angka.
        html = html.replace(/^\d+\.\s+(.+)/gm, '<li>$1</li>');

        // 11. Line breaks
        html = html.replace(/\n/g, '<br>');

        // 12. Rapikan spasi <br> di dalam dan di sekitar list
        html = html.replace(/<\/li><br>/g, '</li>');
        html = html.replace(/<br><li>/g, '<li>');
        html = html.replace(/<br><\/ul>/g, '</ul>');
        html = html.replace(/<br><ul>/g, '<ul>');
        html = html.replace(/(<br\s*\/?>\s*){3,}/gi, '<br><br>');

        // 13. Hapus tag <br> yang menempel di awal atau akhir output
        html = html.replace(/^(<br\s*\/?>\s*)+|(<br\s*\/?>\s*)+$/gi, '');

        return html.trim();
    }

    function disableActiveConfirmButtons() {
        document.querySelectorAll('.chatbot-confirm-actions button').forEach(btn => {
            btn.disabled = true;
            btn.style.opacity = '0.5';
            btn.style.cursor = 'not-allowed';
        });
        if (Array.isArray(chatMessagesHistory) && chatMessagesHistory.length > 0) {
            chatMessagesHistory.forEach(m => { if (m && m.isConfirmation) m.isConfirmation = false; });
            saveChatHistoryToStorage();
        }
    }

    function handleConfirmationAction(btn, commandText) {
        if (btn && btn.disabled) return;
        disableActiveConfirmButtons();
        sendQuickMessage(commandText);
    }

    async function sendChatMessage() {
        if (chatbotIsSending) return;

        if (CHATBOT_CAN_USE_DOCS && stagedChatbotFile) {
            await uploadStagedChatbotFile();
            return;
        }

        const input = document.getElementById('chatbot-input');
        const message = input.value.trim();

        if (!message) return;

        disableActiveConfirmButtons();
        input.value = '';

        chatbotIsSending = true;
        document.getElementById('chatbot-send-btn').disabled = true;

        addUserMessage(message);
        showTypingIndicator();

        try {
            let response = await fetch(CHATBOT_CHAT_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ message: message }),
            });

            // Mitigasi 419: Auto-Refresh CSRF Token & Retry Sekali
            if (response.status === 419) {
                try {
                    const tokenRes = await fetch('{{ route("csrf.token") }}', {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    });
                    const tokenData = await tokenRes.json();
                    if (tokenData && tokenData.token) {
                        const freshToken = tokenData.token;
                        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', freshToken);
                        document.querySelectorAll('input[name="_token"]').forEach(input => input.value = freshToken);

                        response = await fetch(CHATBOT_CHAT_URL, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': freshToken,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ message: message }),
                        });
                    }
                } catch (retryErr) {}
            }

            let data = null;
            try {
                data = await response.json();
            } catch (parseErr) {
                data = { success: false, reply: '⚠️ Server mengembalikan respons yang tidak valid. Silakan muat ulang halaman (F5) lalu coba lagi.' };
            }
            removeTypingIndicator();

            // Penanganan Khusus Status Blokir Sementara (Batas 3x Toxic/Vulgar)
            if (data && data.is_blocked) {
                addAiMessage(data.reply);
                const chatInput = document.getElementById('chatbot-input');
                const sendBtn = document.getElementById('chatbot-send-btn');
                if (chatInput) {
                    chatInput.disabled = true;
                    chatInput.placeholder = 'Akses Chatbot diblokir sementara (15 menit)...';
                    chatInput.style.backgroundColor = '#fef2f2';
                    chatInput.style.borderColor = '#fca5a5';
                    chatInput.style.color = '#991b1b';
                }
                if (sendBtn) {
                    sendBtn.disabled = true;
                    sendBtn.style.opacity = '0.4';
                    sendBtn.style.cursor = 'not-allowed';
                }
                return;
            }

            if (response.ok && data && data.success) {
                addAiMessage(data.reply, data.is_confirmation);

                // SINKRONISASI REAL-TIME SENYAP: Perbarui tampilan halaman di tempat tanpa reload/pindah menu
                if (data.action_executed) {
                    broadcastClassDataSync();
                    if (typeof window.showToast === 'function') {
                        window.showToast('success', 'Data berhasil diperbarui dan disinkronkan secara otomatis.', { title: 'Perubahan Berhasil' });
                    }
                    if (typeof window.syncPageQuietly === 'function') {
                        window.syncPageQuietly({ fromExternalTab: false });
                    }
                }
            } else if (response.status === 401) {
                addAiMessage('🔒 Sesi login Anda telah habis. Silakan masuk kembali untuk menggunakan Asisten.');
                if (typeof window.handleSessionExpired === 'function') {
                    window.handleSessionExpired('{{ route("login", ["timeout" => 1]) }}');
                } else {
                    setTimeout(() => {
                        window.location.href = '{{ route("login", ["timeout" => 1]) }}';
                    }, 1200);
                }
            } else if (response.status === 419) {
                if (typeof refreshCsrfToken === 'function') {
                    refreshCsrfToken(false);
                }
                addAiMessage('🔄 Token keamanan diperbarui otomatis. Silakan kirim ulang pesan Anda.');
                if (typeof window.showToast === 'function') {
                    window.showToast('warning', 'Token sesi diperbarui otomatis. Silakan kirim ulang pesan Anda.');
                }
            } else {
                const validationMsg = (data && data.errors && data.errors.message && data.errors.message[0]) ? data.errors.message[0] : null;
                const errMsg = (data && data.reply)
                    ? data.reply
                    : (validationMsg
                        ? '⚠️ ' + validationMsg
                        : (response.status >= 500
                            ? '⚠️ Terjadi gangguan sementara saat memproses aksi di server. Silakan coba kirim ulang perintah Anda.'
                            : (data && data.message ? '⚠️ ' + data.message : 'Maaf, terjadi kesalahan. Silakan coba lagi.')));
                addAiMessage(errMsg);
                if (typeof window.showToast === 'function') {
                    window.showToast('error', errMsg.replace(/^⚠️\s*/, ''), { title: 'Aksi AI Gagal' });
                }
            }
        } catch (error) {
            removeTypingIndicator();
            addAiMessage('⚠️ Gagal terhubung ke server. Pastikan koneksi internet Anda stabil dan coba lagi.');
            if (typeof window.showToast === 'function') {
                window.showToast('error', 'Gagal terhubung ke server. Periksa koneksi internet Anda.', { title: 'Koneksi Gagal' });
            }
        } finally {
            chatbotIsSending = false;
            const chatInput = document.getElementById('chatbot-input');
            const sendBtn = document.getElementById('chatbot-send-btn');
            if (chatInput && !chatInput.disabled) {
                chatInput.focus();
            }
            if (sendBtn && (!chatInput || !chatInput.disabled)) {
                sendBtn.disabled = false;
            }
        }
    }

    function sendQuickMessage(text) {
        document.getElementById('chatbot-input').value = text;
        sendChatMessage();
    }

    async function clearChatHistory() {
        if (!confirm('Hapus semua riwayat percakapan dengan AI?')) return;

        chatMessagesHistory = [];
        sessionStorage.removeItem('ups_chatbot_active_messages');

        try {
            await fetch(CHATBOT_CLEAR_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json',
                },
            });
        } catch (e) {
            // ignore
        }

        // Reset UI
        const container = document.getElementById('chatbot-messages');
        if (container) {
            const contextActionsEl = document.getElementById('chatbot-context-quick-actions');
            const actionsHtml = contextActionsEl 
                ? contextActionsEl.outerHTML 
                : `<div class="chatbot-quick-actions"><button class="chatbot-quick-btn" onclick="sendQuickMessage('Berapa saldo kas kelas saat ini?')">💰 Saldo Kas</button></div>`;

            container.innerHTML = `
                <div class="chatbot-welcome">
                    <div class="chatbot-welcome-icon">
                        ${CHATBOT_AVATAR_IMG_MD}
                    </div>
                    <h4>HY, Percakapan Direset!</h4>
                    <p>Riwayat percakapan telah dihapus. Silakan mulai percakapan baru dengan topik seputar halaman ini:</p>
                    ${actionsHtml}
                </div>
            `;
        }
        if (typeof window.showToast === 'function') {
            window.showToast('success', 'Riwayat percakapan AI berhasil dihapus.');
        }
    }

    // Broadcast sinkronisasi lintas-tab dan lintas-role
    function broadcastClassDataSync() {
        if (typeof window.broadcastClassDataSync === 'function') {
            window.broadcastClassDataSync();
            return;
        }
        try {
            if (typeof window.BroadcastChannel !== 'undefined') {
                const bc = new BroadcastChannel('ups_class_data_sync_channel');
                bc.postMessage({ type: 'DATA_SYNC', timestamp: Date.now() });
            }
            localStorage.setItem('ups_class_data_sync_timestamp', Date.now().toString());
        } catch (e) {}
    }

    // Inisialisasi dan pulihkan status chatbot secara asinkron tanpa memblokir thread render utama
    function initChatbotState() {
        loadChatHistoryFromStorage();
    }
    if ('requestIdleCallback' in window) {
        requestIdleCallback(initChatbotState, { timeout: 1200 });
    } else {
        window.addEventListener('load', function() {
            setTimeout(initChatbotState, 150);
        });
    }

    // Close modals and chatbot with Escape key in priority order
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const imgModal = document.getElementById('chatbot-image-modal');
            if (imgModal && imgModal.style.display === 'flex') {
                return;
            }
            @if($canUseDocTools)
            const lensModal = document.getElementById('chatbot-lens-modal');
            if (lensModal && lensModal.classList.contains('is-open')) {
                if (typeof closeChatbotLensModal === 'function') {
                    closeChatbotLensModal();
                }
                return;
            }
            @endif
            if (chatbotIsOpen) {
                toggleChatbot();
            }
        }
    });

    // Tombol apung geser (draggable FAB kompatibel mouse & touch)
    (function initDraggableFab() {
        const fab = document.getElementById('chatbot-fab');
        if (!fab) return;

        let isDragging = false;
        let hasMoved = false;
        let startX = 0;
        let startY = 0;
        let initialLeft = 0;
        let initialTop = 0;
        const dragThreshold = 6; // px to differentiate click vs drag

        function clamp(val, min, max) {
            return Math.max(min, Math.min(val, max));
        }

        function getClientPos(e) {
            if (e.touches && e.touches.length > 0) {
                return { x: e.touches[0].clientX, y: e.touches[0].clientY };
            }
            if (e.changedTouches && e.changedTouches.length > 0) {
                return { x: e.changedTouches[0].clientX, y: e.changedTouches[0].clientY };
            }
            return { x: e.clientX, y: e.clientY };
        }

        function syncHyBubblePlacement() {
            const rect = fab.getBoundingClientRect();
            fab.classList.toggle('hy-below', rect.top < 52);
            fab.classList.toggle('hy-left', rect.left < 32);
        }

        function restoreFabPosition() {
            try {
                const saved = localStorage.getItem('ups_chatbot_fab_position');
                if (saved) {
                    const pos = JSON.parse(saved);
                    const margin = 12;
                    const maxLeft = window.innerWidth - (fab.offsetWidth || 60) - margin;
                    const maxTop = window.innerHeight - (fab.offsetHeight || 60) - margin;

                    if (typeof pos.x === 'number' && typeof pos.y === 'number') {
                        fab.style.left = clamp(pos.x, margin, maxLeft) + 'px';
                        fab.style.top = clamp(pos.y, margin, maxTop) + 'px';
                        fab.style.right = 'auto';
                        fab.style.bottom = 'auto';
                    }
                }
            } catch (err) {}
            syncHyBubblePlacement();
        }

        window.addEventListener('resize', function() {
            if (fab.style.left && fab.style.top) {
                const margin = 12;
                const curLeft = parseFloat(fab.style.left) || 0;
                const curTop = parseFloat(fab.style.top) || 0;
                const maxLeft = window.innerWidth - (fab.offsetWidth || 60) - margin;
                const maxTop = window.innerHeight - (fab.offsetHeight || 60) - margin;
                fab.style.left = clamp(curLeft, margin, maxLeft) + 'px';
                fab.style.top = clamp(curTop, margin, maxTop) + 'px';
            }
            syncHyBubblePlacement();
        });

        function onDragStart(e) {
            // Ignore right clicks
            if (e.type === 'mousedown' && e.button !== 0) return;

            const pos = getClientPos(e);
            startX = pos.x;
            startY = pos.y;
            hasMoved = false;

            const rect = fab.getBoundingClientRect();
            initialLeft = rect.left;
            initialTop = rect.top;

            isDragging = true;
            fab.classList.add('is-dragging');

            document.addEventListener('mousemove', onDragMove, { passive: false });
            document.addEventListener('mouseup', onDragEnd);
            document.addEventListener('touchmove', onDragMove, { passive: false });
            document.addEventListener('touchend', onDragEnd);
            document.addEventListener('touchcancel', onDragEnd);
        }

        function onDragMove(e) {
            if (!isDragging) return;

            const pos = getClientPos(e);
            const dx = pos.x - startX;
            const dy = pos.y - startY;

            if (Math.abs(dx) > dragThreshold || Math.abs(dy) > dragThreshold) {
                hasMoved = true;
            }

            if (hasMoved) {
                if (e.cancelable) e.preventDefault(); // prevent viewport scrolling during touch drag

                const margin = 8;
                const maxLeft = window.innerWidth - (fab.offsetWidth || 56) - margin;
                const maxTop = window.innerHeight - (fab.offsetHeight || 56) - margin;

                const newLeft = clamp(initialLeft + dx, margin, maxLeft);
                const newTop = clamp(initialTop + dy, margin, maxTop);

                fab.style.left = newLeft + 'px';
                fab.style.top = newTop + 'px';
                fab.style.right = 'auto';
                fab.style.bottom = 'auto';
                syncHyBubblePlacement();
            }
        }

        function onDragEnd(e) {
            if (!isDragging) return;
            isDragging = false;
            fab.classList.remove('is-dragging');

            document.removeEventListener('mousemove', onDragMove);
            document.removeEventListener('mouseup', onDragEnd);
            document.removeEventListener('touchmove', onDragMove);
            document.removeEventListener('touchend', onDragEnd);
            document.removeEventListener('touchcancel', onDragEnd);

            if (hasMoved) {
                // Save final position to localStorage
                const rect = fab.getBoundingClientRect();
                try {
                    localStorage.setItem('ups_chatbot_fab_position', JSON.stringify({
                        x: Math.round(rect.left),
                        y: Math.round(rect.top)
                    }));
                } catch (err) {}
            } else {
                // Regular tap or click without dragging
                toggleChatbot();
            }
        }

        fab.addEventListener('mousedown', onDragStart);
        fab.addEventListener('touchstart', onDragStart, { passive: true });

        // Keyboard accessibility
        fab.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggleChatbot();
            }
        });

        // Initialize position
        restoreFabPosition();
    })();

    // Panel chatbot geser (draggable panel kompatibel mouse & touch di HP/Tablet/Desktop)
    (function initDraggablePanel() {
        const panel = document.getElementById('chatbot-panel');
        const header = document.getElementById('chatbot-header') || (panel ? panel.querySelector('.chatbot-header') : null);
        if (!panel || !header) return;

        let isDragging = false;
        let hasMoved = false;
        let startX = 0;
        let startY = 0;
        let initialLeft = 0;
        let initialTop = 0;
        let currentLeft = 0;
        let currentTop = 0;
        const dragThreshold = 4;

        function clamp(val, min, max) {
            return Math.max(min, Math.min(val, max));
        }

        function getClientPos(e) {
            if (e.touches && e.touches.length > 0) {
                return { x: e.touches[0].clientX, y: e.touches[0].clientY };
            }
            if (e.changedTouches && e.changedTouches.length > 0) {
                return { x: e.changedTouches[0].clientX, y: e.changedTouches[0].clientY };
            }
            return { x: e.clientX, y: e.clientY };
        }

        function restorePanelPosition() {
            try {
                const saved = localStorage.getItem('ups_chatbot_panel_position');
                if (saved) {
                    const pos = JSON.parse(saved);
                    const margin = 8;
                    const panelWidth = panel.offsetWidth || (window.innerWidth <= 640 ? window.innerWidth - 24 : 400);
                    const panelHeight = panel.offsetHeight || 480;
                    const maxLeft = Math.max(margin, window.innerWidth - panelWidth - margin);
                    const maxTop = Math.max(margin, window.innerHeight - panelHeight - margin);

                    if (typeof pos.x === 'number' && typeof pos.y === 'number') {
                        panel.classList.add('is-positioned');
                        panel.style.left = clamp(pos.x, margin, maxLeft) + 'px';
                        panel.style.top = clamp(pos.y, margin, maxTop) + 'px';
                        panel.style.right = 'auto';
                        panel.style.bottom = 'auto';
                    }
                }
            } catch (err) {}
        }
        window.restoreChatbotPanelPosition = restorePanelPosition;

        function onHeaderDragStart(e) {
            // Abaikan klik pada tombol di header (seperti tombol hapus riwayat & tutup)
            if (e.target.closest('button')) return;
            if (e.type === 'mousedown' && e.button !== 0) return;

            const pos = getClientPos(e);
            startX = pos.x;
            startY = pos.y;
            hasMoved = false;

            const rect = panel.getBoundingClientRect();
            initialLeft = rect.left;
            initialTop = rect.top;
            currentLeft = initialLeft;
            currentTop = initialTop;

            isDragging = true;
            panel.classList.add('panel-is-dragging');
            panel.style.transition = 'none';

            document.addEventListener('mousemove', onHeaderDragMove, { passive: false });
            document.addEventListener('mouseup', onHeaderDragEnd);
            document.addEventListener('touchmove', onHeaderDragMove, { passive: false });
            document.addEventListener('touchend', onHeaderDragEnd);
            document.addEventListener('touchcancel', onHeaderDragEnd);
        }

        function onHeaderDragMove(e) {
            if (!isDragging) return;

            const pos = getClientPos(e);
            const dx = pos.x - startX;
            const dy = pos.y - startY;

            if (Math.abs(dx) > dragThreshold || Math.abs(dy) > dragThreshold) {
                hasMoved = true;
            }

            if (hasMoved) {
                if (e.cancelable) e.preventDefault();

                panel.classList.add('is-positioned');
                const margin = 8;
                const panelWidth = panel.offsetWidth || (window.innerWidth <= 640 ? window.innerWidth - 24 : 400);
                const panelHeight = panel.offsetHeight || 480;
                const maxLeft = Math.max(margin, window.innerWidth - panelWidth - margin);
                const maxTop = Math.max(margin, window.innerHeight - panelHeight - margin);

                currentLeft = clamp(initialLeft + dx, margin, maxLeft);
                currentTop = clamp(initialTop + dy, margin, maxTop);

                panel.style.left = currentLeft + 'px';
                panel.style.top = currentTop + 'px';
                panel.style.right = 'auto';
                panel.style.bottom = 'auto';
            }
        }

        function onHeaderDragEnd() {
            if (!isDragging) return;
            isDragging = false;
            panel.classList.remove('panel-is-dragging');
            panel.style.transition = '';

            document.removeEventListener('mousemove', onHeaderDragMove);
            document.removeEventListener('mouseup', onHeaderDragEnd);
            document.removeEventListener('touchmove', onHeaderDragMove);
            document.removeEventListener('touchend', onHeaderDragEnd);
            document.removeEventListener('touchcancel', onHeaderDragEnd);

            if (hasMoved) {
                try {
                    localStorage.setItem('ups_chatbot_panel_position', JSON.stringify({
                        x: Math.round(currentLeft),
                        y: Math.round(currentTop)
                    }));
                } catch (err) {}
            }
        }

        header.addEventListener('mousedown', onHeaderDragStart);
        header.addEventListener('touchstart', onHeaderDragStart, { passive: true });

        window.addEventListener('resize', function() {
            if (panel.style.left && panel.style.top) {
                const margin = 8;
                const curLeft = parseFloat(panel.style.left) || 0;
                const curTop = parseFloat(panel.style.top) || 0;
                const panelWidth = panel.offsetWidth || (window.innerWidth <= 640 ? window.innerWidth - 24 : 400);
                const panelHeight = panel.offsetHeight || 480;
                const maxLeft = Math.max(margin, window.innerWidth - panelWidth - margin);
                const maxTop = Math.max(margin, window.innerHeight - panelHeight - margin);
                panel.style.left = clamp(curLeft, margin, maxLeft) + 'px';
                panel.style.top = clamp(curTop, margin, maxTop) + 'px';
            }
        });

        restorePanelPosition();
    })();

    let stagedChatbotFile = null;
    let stagedChatbotThumbUrl = null;

    @if($canUseDocTools)
    // Document upload, editable draft confirmation, and live Lens scanner (officer roles only)
    window._chatbotDraftStore = window._chatbotDraftStore || {};
    let lensStream = null;
    let lensFacingMode = 'environment';
    let lensTorchEnabled = false;
    let lensAutoActive = false;
    let lensAutoTimer = null;
    let lensRequestBusy = false;
    let lensLastMotionFrame = null;
    let lensActiveDraft = null;

    function formatFileSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    function formatRupiahUi(num) {
        const val = Math.round(Number(num) || 0);
        return 'Rp ' + val.toLocaleString('id-ID');
    }

    async function fetchWithCsrfRetry(url, options) {
        let res = await fetch(url, options);
        if (res.status === 401) {
            if (typeof window.handleSessionExpired === 'function') {
                window.handleSessionExpired('{{ route("login") }}');
            }
            return res;
        }
        if (res.status === 419) {
            try {
                const tokenRes = await fetch('{{ route("csrf.token") }}', {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (tokenRes.status === 401) {
                    if (typeof window.handleSessionExpired === 'function') {
                        window.handleSessionExpired('{{ route("login") }}');
                    }
                    return tokenRes;
                }
                const tokenData = await tokenRes.json();
                if (tokenData && tokenData.token) {
                    const fresh = tokenData.token;
                    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', fresh);
                    document.querySelectorAll('input[name="_token"]').forEach(el => { el.value = fresh; });
                    const retryHeaders = Object.assign({}, options.headers || {}, { 'X-CSRF-TOKEN': fresh });
                    res = await fetch(url, Object.assign({}, options, { headers: retryHeaders }));
                }
            } catch (err) {}
        }
        return res;
    }

    window.triggerChatbotFilePicker = function() {
        const picker = document.getElementById('chatbot-file-input');
        if (picker) {
            picker.value = '';
            picker.click();
        }
    };

    window.handleChatbotFileSelected = function(inputEl) {
        const file = inputEl && inputEl.files && inputEl.files[0] ? inputEl.files[0] : null;
        if (!file) return;
        stageChatbotFile(file);
    };

    function compressImageFileForUpload(file) {
        return new Promise((resolve) => {
            const img = new Image();
            const objUrl = URL.createObjectURL(file);
            img.onload = function() {
                URL.revokeObjectURL(objUrl);
                const maxDim = 2048;
                const scale = Math.min(1, maxDim / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
                const w = Math.max(32, Math.round((img.naturalWidth || 1) * scale));
                const h = Math.max(32, Math.round((img.naturalHeight || 1) * scale));
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d');
                if (!ctx) { resolve(file); return; }
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, w, h);
                ctx.drawImage(img, 0, 0, w, h);
                canvas.toBlob((blob) => {
                    if (!blob || blob.size <= 0) { resolve(file); return; }
                    const baseName = file.name.replace(/\.[^.]+$/, '') || 'dokumen';
                    resolve(new File([blob], baseName + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.90);
            };
            img.onerror = function() {
                URL.revokeObjectURL(objUrl);
                resolve(file);
            };
            img.src = objUrl;
        });
    }

    async function stageChatbotFile(file) {
        const maxBytes = 4 * 1024 * 1024;
        const maxRawImageBytes = 15 * 1024 * 1024;
        const allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'csv', 'xlsx'];
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const isImg = ['jpg', 'jpeg', 'png', 'webp'].includes(ext);

        if (!allowedExt.includes(ext)) {
            addAiMessage('Format berkas tidak didukung. Gunakan JPG, PNG, WEBP, PDF, CSV, atau XLSX.');
            return;
        }
        if (file.size <= 0 || (!isImg && file.size > maxBytes) || (isImg && file.size > maxRawImageBytes)) {
            addAiMessage(isImg ? 'Ukuran foto terlalu besar (maksimal 15 MB).' : 'Ukuran berkas melebihi batas maksimal 4 MB.');
            return;
        }

        let preparedFile = file;
        if (isImg && file.size > 1500000) {
            preparedFile = await compressImageFileForUpload(file);
            if (preparedFile.size > maxBytes) {
                addAiMessage('Ukuran gambar masih melebihi 4 MB setelah kompresi. Coba ambil foto lebih dekat.');
                return;
            }
        }

        clearStagedChatbotFile();
        stagedChatbotFile = preparedFile;

        const bar = document.getElementById('chatbot-file-staging');
        const thumb = document.getElementById('chatbot-staging-thumb');
        const icon = document.getElementById('chatbot-staging-icon');
        const nameEl = document.getElementById('chatbot-staging-name');
        const subEl = document.getElementById('chatbot-staging-sub');

        if (nameEl) nameEl.textContent = preparedFile.name;
        if (subEl) subEl.textContent = formatFileSize(preparedFile.size) + ' · Siap dipindai, klik Kirim';

        if (isImg && thumb && icon) {
            stagedChatbotThumbUrl = URL.createObjectURL(preparedFile);
            thumb.src = stagedChatbotThumbUrl;
            thumb.style.display = 'block';
            icon.style.display = 'none';
        } else if (thumb && icon) {
            thumb.style.display = 'none';
            icon.style.display = 'flex';
        }

        if (bar) bar.classList.add('is-visible');
        const chatInput = document.getElementById('chatbot-input');
        if (chatInput) chatInput.focus();
    }

    window.clearStagedChatbotFile = function() {
        stagedChatbotFile = null;
        if (stagedChatbotThumbUrl) {
            URL.revokeObjectURL(stagedChatbotThumbUrl);
            stagedChatbotThumbUrl = null;
        }
        const bar = document.getElementById('chatbot-file-staging');
        const thumb = document.getElementById('chatbot-staging-thumb');
        const picker = document.getElementById('chatbot-file-input');
        if (bar) bar.classList.remove('is-visible');
        if (thumb) {
            thumb.src = '';
            thumb.style.display = 'none';
        }
        if (picker) picker.value = '';
    };

    async function uploadStagedChatbotFile() {
        if (!stagedChatbotFile || chatbotIsSending) return;

        const fileToSend = stagedChatbotFile;
        const input = document.getElementById('chatbot-input');
        const note = input ? input.value.trim() : '';

        disableActiveConfirmButtons();
        if (input) input.value = '';
        clearStagedChatbotFile();

        chatbotIsSending = true;
        const sendBtn = document.getElementById('chatbot-send-btn');
        if (sendBtn) sendBtn.disabled = true;

        const userLabel = 'Mengunggah berkas: ' + fileToSend.name + (note ? '\nCatatan: ' + note : '');
        addUserMessage(userLabel);
        showTypingIndicator();

        try {
            const formData = new FormData();
            formData.append('file', fileToSend);
            if (note) formData.append('note', note);

            const res = await fetchWithCsrfRetry(CHATBOT_UPLOAD_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json',
                },
                body: formData,
            });

            let data = null;
            try {
                data = await res.json();
            } catch (e) {
                data = { success: false, reply: 'Server mengembalikan respons tidak valid saat memproses berkas.' };
            }
            removeTypingIndicator();

            if (res.ok && data && data.success && data.draft) {
                renderDocumentDraftMessage(data.draft);
            } else {
                const errMsg = (data && data.reply)
                    || (data && data.errors && data.errors.file && data.errors.file[0])
                    || (data && data.message)
                    || 'Berkas gagal divalidasi oleh sistem.';
                addAiMessage(errMsg);
            }
        } catch (err) {
            removeTypingIndicator();
            addAiMessage('Gagal mengunggah berkas ke server. Periksa koneksi jaringan lalu coba lagi.');
        } finally {
            chatbotIsSending = false;
            if (sendBtn) sendBtn.disabled = false;
            if (input && !input.disabled) input.focus();
        }
    }

    function renderDocumentDraftMessage(draft) {
        if (!draft || !draft.draft_id) return;
        window._chatbotDraftStore[draft.draft_id] = draft;

        const container = document.getElementById('chatbot-messages');
        if (!container) return;

        const wrapper = document.createElement('div');
        wrapper.className = 'chatbot-msg chatbot-msg-ai';
        wrapper.setAttribute('data-draft-wrapper', draft.draft_id);

        const confClass = draft.confidence === 'high' ? 'is-high' : 'is-warn';
        const confLabel = draft.confidence === 'high' ? 'Akurasi Tinggi' : (draft.confidence === 'medium' ? 'Periksa Angka' : 'Verifikasi Ketat');
        const sourceLabel = draft.source === 'chatbot_lens' ? 'Pemindai Kamera' : (draft.is_image ? 'Verifikasi Dokumen' : 'Analisis Berkas');

        let warningsHtml = '';
        if (Array.isArray(draft.warnings) && draft.warnings.length > 0) {
            warningsHtml = '<div class="chatbot-draft-alert">'
                + draft.warnings.map(w => '<div>• ' + escapeHtml(w) + '</div>').join('')
                + '</div>';
        }

        let auditHtml = '';
        const vc = draft.validation_checks || {};
        const auditTags = [];
        if (Number(draft.verification_passes || 1) >= 2) {
            auditTags.push('Audit Ulang 2-Tahap');
        }
        if (vc.image_quality === 'sharp') auditTags.push('Gambar Tajam');
        else if (vc.image_quality === 'acceptable') auditTags.push('Gambar Cukup Jelas');
        if (vc.math_consistent === true) auditTags.push('Hitungan Cocok');
        else if (vc.math_consistent === false) auditTags.push('Cek Total Hitungan');

        if (auditTags.length > 0 || (vc.analysis_summary && vc.analysis_summary.trim() !== '')) {
            auditHtml = `
                <div style="margin:6px 0 8px; padding:7px 9px; border-radius:8px; background:#f8fafc; border:1px solid #cbd5e1; font-size:10.5px; color:#334155; line-height:1.45;">
                    <div style="font-weight:700; color:#0f172a; margin-bottom:2px;">Hasil Verifikasi: ${escapeHtml(auditTags.join(' · ') || 'Terverifikasi')}</div>
                    ${vc.analysis_summary ? '<div>' + escapeHtml(vc.analysis_summary) + '</div>' : ''}
                </div>
            `;
        }

        let previewRowHtml = '';
        if (draft.preview_url) {
            previewRowHtml = `
                <div class="chatbot-draft-preview-row">
                    <button type="button" class="chatbot-draft-thumb-btn" data-preview-url="${escapeHtml(draft.preview_url)}" data-preview-caption="${escapeHtml(draft.original_name || 'Pratinjau Dokumen')}" onclick="openChatbotImageModal(this.dataset.previewUrl, this.dataset.previewCaption)" aria-label="Perbesar pratinjau dokumen">
                        <img src="${escapeHtml(draft.preview_url)}" alt="Pratinjau dokumen terunggah" width="72" height="54">
                    </button>
                    <div style="min-width:0; flex:1; font-size:11px; color:#334155;">
                        <div style="font-weight:700; color:#0f172a; word-break:break-word;">${escapeHtml(draft.summary || draft.title)}</div>
                        <div style="margin-top:2px; color:#475569;">Klik gambar untuk perbesar · Sumber: ${escapeHtml(sourceLabel)}</div>
                    </div>
                </div>
            `;
        } else {
            previewRowHtml = `<div style="font-size:11.5px; color:#334155; margin-bottom:8px;">${escapeHtml(draft.summary || draft.title)} · Sumber: ${escapeHtml(sourceLabel)}</div>`;
        }

        const bodyHtml = buildDraftBodyHtml(draft);
        const readyRowsCount = draft.stats ? Number(draft.stats.ready || 0) : 1;
        const confirmDisabled = (draft.stats && readyRowsCount <= 0) ? 'disabled' : '';
        const confirmText = draft.stats
            ? ('Simpan ' + readyRowsCount + ' Baris Valid')
            : 'Konfirmasi & Simpan';

        wrapper.innerHTML = `
            <div class="chatbot-msg-avatar" title="Asisten AI Kelas Informatika">${CHATBOT_AVATAR_IMG_SM}</div>
            <div style="max-width: 90%; min-width: 0; display: flex; flex-direction: column; align-items: flex-start;">
                <div class="chatbot-msg-meta">
                    <span class="chatbot-msg-name">Asisten AI Kelas</span>
                    <span class="chatbot-msg-tag chatbot-tag-ai">Validasi Draft</span>
                </div>
                <div class="chatbot-msg-bubble" style="width:100%;">
                    <div class="chatbot-draft-card" id="draft-card-${escapeHtml(draft.draft_id)}">
                        <div class="chatbot-draft-header">
                            <h5 class="chatbot-draft-title">${escapeHtml(draft.title)}</h5>
                            <span class="chatbot-draft-badge ${confClass}">${escapeHtml(confLabel)}</span>
                        </div>
                        ${previewRowHtml}
                        ${auditHtml}
                        ${warningsHtml}
                        ${bodyHtml}
                        <div class="chatbot-draft-actions">
                            <button type="button" class="chatbot-draft-confirm-btn" id="draft-confirm-btn-${escapeHtml(draft.draft_id)}" ${confirmDisabled} data-draft-id="${escapeHtml(draft.draft_id)}" onclick="confirmChatbotDocumentDraft(this.dataset.draftId, this)">
                                ${escapeHtml(confirmText)}
                            </button>
                            <button type="button" class="chatbot-draft-cancel-btn" data-draft-id="${escapeHtml(draft.draft_id)}" onclick="cancelChatbotDocumentDraft(this.dataset.draftId, this)">
                                Batalkan
                            </button>
                        </div>
                    </div>
                </div>
                <span class="chatbot-msg-time">${getTimeString()}</span>
            </div>
        `;

        container.appendChild(wrapper);
        scrollToBottom();
    }

    function buildDraftBodyHtml(draft) {
        const id = escapeHtml(draft.draft_id);

        if (draft.kind === 'single_transaction') {
            const d = draft.data || {};
            let itemsHtml = '';
            if (Array.isArray(d.items) && d.items.length > 0) {
                const itemRows = d.items.slice(0, 8).map(it => {
                    const qtyPart = Number(it.qty || 1) > 1 ? (' (' + Number(it.qty) + 'x)') : '';
                    const pricePart = Number(it.price || 0) > 0 ? (' - ' + formatRupiahUi(it.price)) : '';
                    return '<li>' + escapeHtml(it.name || '') + qtyPart + pricePart + '</li>';
                }).join('');
                const extraCount = d.items.length > 8 ? ('<li>...dan ' + (d.items.length - 8) + ' item lainnya</li>') : '';
                itemsHtml = `
                    <div style="margin-bottom:8px; padding:7px 9px; border-radius:8px; background:#f8fafc; border:1px solid #e2e8f0; font-size:10.5px; color:#334155;">
                        <div style="font-weight:700; color:#0f172a; margin-bottom:3px;">Rincian Item Terbaca:</div>
                        <ul style="margin:0; padding-left:16px;">${itemRows}${extraCount}</ul>
                    </div>
                `;
            }
            return `
                ${itemsHtml}
                <div class="chatbot-draft-grid">
                    <div class="chatbot-draft-field">
                        <label for="df-type-${id}">Jenis Transaksi</label>
                        <select id="df-type-${id}">
                            <option value="pengeluaran" ${d.type === 'pengeluaran' ? 'selected' : ''}>Pengeluaran</option>
                            <option value="pemasukan" ${d.type === 'pemasukan' ? 'selected' : ''}>Pemasukan</option>
                        </select>
                    </div>
                    <div class="chatbot-draft-field">
                        <label for="df-amount-${id}">Nominal (Rp)</label>
                        <input type="number" id="df-amount-${id}" min="500" step="100" value="${Number(d.amount || 0)}">
                    </div>
                    <div class="chatbot-draft-field is-full">
                        <label for="df-date-${id}">Tanggal Transaksi</label>
                        <input type="date" id="df-date-${id}" min="2024-01-01" max="2028-12-31" value="${escapeHtml(d.date || '')}">
                    </div>
                    <div class="chatbot-draft-field is-full">
                        <label for="df-desc-${id}">Keterangan</label>
                        <input type="text" id="df-desc-${id}" maxlength="220" value="${escapeHtml(d.description || '')}">
                    </div>
                </div>
            `;
        }

        if (draft.kind === 'single_dues') {
            const d = draft.data || {};
            const paid = Array.isArray(d.already_paid_weeks) ? d.already_paid_weeks : [];
            const selected = Array.isArray(d.weeks) ? d.weeks : [];
            const options = Array.isArray(draft.students_options) ? draft.students_options : [];

            let optsHtml = '<option value="">-- Pilih Mahasiswa --</option>';
            options.forEach(st => {
                const isSel = Number(st.id) === Number(d.student_id) ? 'selected' : '';
                optsHtml += `<option value="${Number(st.id)}" ${isSel}>${escapeHtml(st.name)} (${escapeHtml(st.npm)})</option>`;
            });

            let weeksHtml = '';
            for (let w = 1; w <= 4; w++) {
                const isPaid = paid.includes(w);
                const isChecked = !isPaid && selected.includes(w);
                weeksHtml += `
                    <label class="chatbot-draft-week-chip ${isPaid ? 'is-paid' : ''}">
                        <input type="checkbox" name="df-weeks-${id}" value="${w}" ${isChecked ? 'checked' : ''} ${isPaid ? 'disabled' : ''} onchange="recalcSingleDuesTotal('${id}')">
                        <span>Mg ${w}${isPaid ? ' (Lunas)' : ''}</span>
                    </label>
                `;
            }

            return `
                <div class="chatbot-draft-grid">
                    <div class="chatbot-draft-field is-full">
                        <label for="df-student-${id}">Mahasiswa</label>
                        <select id="df-student-${id}">${optsHtml}</select>
                    </div>
                    <div class="chatbot-draft-field">
                        <label for="df-month-${id}">Bulan (1-12)</label>
                        <input type="number" id="df-month-${id}" min="1" max="12" value="${Number(d.month || 1)}">
                    </div>
                    <div class="chatbot-draft-field">
                        <label for="df-year-${id}">Tahun</label>
                        <input type="number" id="df-year-${id}" min="2024" max="2028" value="${Number(d.year || 2026)}">
                    </div>
                    <div class="chatbot-draft-field is-full">
                        <label>Pilih Minggu Iuran</label>
                        <div class="chatbot-draft-weeks">${weeksHtml}</div>
                    </div>
                    <div class="chatbot-draft-field is-full">
                        <div id="df-dues-total-${id}" style="font-size:11.5px; font-weight:700; color:#0f172a;">
                            Estimasi Total: ${formatRupiahUi(d.calculated_amount || 0)}
                        </div>
                    </div>
                </div>
            `;
        }

        // Batch tables (dues, transactions, or users)
        const stats = draft.stats || { total: 0, ready: 0, skip: 0, error: 0 };
        const rows = Array.isArray(draft.rows) ? draft.rows : [];

        let tableHeaders = '';
        let tableRows = '';

        if (draft.kind === 'batch_dues') {
            const options = Array.isArray(draft.students_options) ? draft.students_options : [];
            tableHeaders = '<th>Pilih</th><th>Mahasiswa</th><th>Periode / Nominal</th><th>Status</th>';
            rows.forEach(r => {
                const idxNum = Number(r.index);
                const isReady = r.status === 'ready';
                const canMapStudent = r.status === 'error' && !r.student_id && options.length > 0 && Number(r.weeks_count || 0) > 0;
                const statusClass = 'is-' + r.status;
                const statusText = isReady ? 'Siap' : (r.status === 'skip' ? 'Lewati' : 'Perlu Cek');
                const periodText = r.period_summary
                    ? escapeHtml(r.period_summary)
                    : (Array.isArray(r.weeks) && r.weeks.length ? ('Mg ' + escapeHtml(r.weeks.join(','))) : '-');
                let studentCell = `<strong>${escapeHtml(r.name)}</strong><br><span style="color:#475569;">${escapeHtml(r.npm || '-')}</span>`;
                if (canMapStudent) {
                    let optsHtml = '<option value="">-- Pilih akun mahasiswa --</option>';
                    options.forEach(st => {
                        optsHtml += `<option value="${Number(st.id)}">${escapeHtml(st.name)} (${escapeHtml(st.npm)})</option>`;
                    });
                    studentCell = `<strong>${escapeHtml(r.name)}</strong>`
                        + `<select id="df-map-student-${id}-${idxNum}" data-draft-id="${id}" data-row-idx="${idxNum}" data-target-input="df-row-${id}" onchange="onDraftStudentSelect(this)" aria-label="Pilih akun untuk ${escapeHtml(r.name)}" style="display:block; width:100%; min-width:120px; margin-top:3px; padding:3px 4px; border:1px solid #94a3b8; border-radius:5px; font-size:10.5px; color:#0f172a; background:#ffffff;">${optsHtml}</select>`;
                }
                tableRows += `
                    <tr>
                        <td><input type="checkbox" id="df-cb-row-${id}-${idxNum}" name="df-row-${id}" value="${idxNum}" ${isReady ? 'checked' : 'disabled'} data-draft-id="${id}" onchange="updateBatchConfirmLabel(this.dataset.draftId)"></td>
                        <td>${studentCell}</td>
                        <td><div style="font-size:10.5px; color:#0f172a;">${periodText}</div><span style="color:#475569;">${r.amount > 0 ? formatRupiahUi(r.amount) : '-'}</span></td>
                        <td><span class="chatbot-row-status ${statusClass}">${statusText}</span><div style="font-size:10px; color:#475569; margin-top:2px;">${escapeHtml(r.reason || '')}</div></td>
                    </tr>
                `;
            });
        } else if (draft.kind === 'batch_combined_kas') {
            const duesRows = Array.isArray(draft.dues_rows) ? draft.dues_rows : [];
            const txRows = Array.isArray(draft.tx_rows) ? draft.tx_rows : [];
            const options = Array.isArray(draft.students_options) ? draft.students_options : [];

            let duesRowsHtml = '';
            duesRows.forEach(r => {
                const idxNum = Number(r.index);
                const isReady = r.status === 'ready';
                const canMapStudent = r.status === 'error' && !r.student_id && options.length > 0 && Number(r.weeks_count || 0) > 0;
                const statusClass = 'is-' + r.status;
                const statusText = isReady ? 'Siap' : (r.status === 'skip' ? 'Lewati' : 'Perlu Cek');
                let studentCell = `<strong>${escapeHtml(r.name)}</strong><br><span style="color:#475569;">${escapeHtml(r.npm || '-')}</span>`;
                if (canMapStudent) {
                    let optsHtml = '<option value="">-- Pilih akun mahasiswa --</option>';
                    options.forEach(st => {
                        optsHtml += `<option value="${Number(st.id)}">${escapeHtml(st.name)} (${escapeHtml(st.npm)})</option>`;
                    });
                    studentCell = `<strong>${escapeHtml(r.name)}</strong>`
                        + `<select id="df-map-student-${id}-${idxNum}" data-draft-id="${id}" data-row-idx="${idxNum}" data-target-input="df-dues-row-${id}" onchange="onDraftStudentSelect(this)" aria-label="Pilih akun untuk ${escapeHtml(r.name)}" style="display:block; width:100%; min-width:120px; margin-top:3px; padding:3px 4px; border:1px solid #94a3b8; border-radius:5px; font-size:10.5px; color:#0f172a; background:#ffffff;">${optsHtml}</select>`;
                }
                duesRowsHtml += `
                    <tr>
                        <td><input type="checkbox" id="df-cb-dues-${id}-${idxNum}" name="df-dues-row-${id}" value="${idxNum}" ${isReady ? 'checked' : 'disabled'} data-draft-id="${id}" onchange="updateBatchConfirmLabel(this.dataset.draftId)"></td>
                        <td>${studentCell}</td>
                        <td><div style="font-size:10.5px; color:#0f172a;">${escapeHtml(r.period_summary || '-')}</div><span style="color:#475569;">${r.amount > 0 ? formatRupiahUi(r.amount) : '-'}</span></td>
                        <td><span class="chatbot-row-status ${statusClass}">${statusText}</span><div style="font-size:10px; color:#475569; margin-top:2px;">${escapeHtml(r.reason || '')}</div></td>
                    </tr>
                `;
            });

            let txRowsHtml = '';
            txRows.forEach(r => {
                const idxNum = Number(r.index);
                const isReady = r.status === 'ready';
                const isChecked = isReady && r.default_checked !== false;
                const statusClass = 'is-' + r.status;
                const statusText = isReady ? (isChecked ? 'Siap' : 'Opsional') : (r.status === 'skip' ? 'Lewati' : 'Error');
                const typeLabel = r.type === 'pemasukan' ? 'Pemasukan' : (r.type === 'pengeluaran' ? 'Pengeluaran' : 'Rekap Saldo');
                const semPart = r.semester ? (' · ' + r.semester) : '';
                txRowsHtml += `
                    <tr>
                        <td><input type="checkbox" name="df-tx-row-${id}" value="${idxNum}" ${isChecked ? 'checked' : ''} ${isReady ? '' : 'disabled'} data-draft-id="${id}" onchange="updateBatchConfirmLabel(this.dataset.draftId)"></td>
                        <td><strong>${escapeHtml(r.description)}</strong><br><span style="color:#475569;">${escapeHtml(typeLabel)} · ${escapeHtml(r.date || '-')}${escapeHtml(semPart)}</span></td>
                        <td style="white-space:nowrap;">${formatRupiahUi(r.amount || 0)}</td>
                        <td><span class="chatbot-row-status ${statusClass}">${statusText}</span><div style="font-size:10px; color:#475569; margin-top:2px;">${escapeHtml(r.reason || '')}</div></td>
                    </tr>
                `;
            });

            return `
                <div class="chatbot-draft-stats">
                    <span class="chatbot-stat-pill is-ready">Iuran Siap: ${Number(stats.dues_ready || 0)}</span>
                    <span class="chatbot-stat-pill is-ready">Mutasi Siap: ${Number(stats.tx_ready || 0)}</span>
                    <span class="chatbot-stat-pill is-skip">Lewati: ${Number(stats.skip || 0)}</span>
                    <span class="chatbot-stat-pill is-error">Perlu Cek: ${Number(stats.error || 0)}</span>
                </div>
                <div style="margin-top:8px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:6px; margin-bottom:4px;">
                        <strong style="font-size:11px; color:#0f172a;">1. Matriks Iuran Mahasiswa (${duesRows.length} baris)</strong>
                        <span style="display:inline-flex; gap:6px;">
                            <button type="button" data-draft-id="${id}" data-target-name="df-dues-row-${id}" onclick="toggleDraftSectionChecks(this.dataset.draftId, this.dataset.targetName, true)" style="font-size:10px; color:#1d4ed8; background:none; border:none; padding:2px 4px; cursor:pointer; font-weight:600;">Pilih Semua</button>
                            <button type="button" data-draft-id="${id}" data-target-name="df-dues-row-${id}" onclick="toggleDraftSectionChecks(this.dataset.draftId, this.dataset.targetName, false)" style="font-size:10px; color:#475569; background:none; border:none; padding:2px 4px; cursor:pointer; font-weight:600;">Kosongkan</button>
                        </span>
                    </div>
                    <div class="chatbot-draft-table-wrap">
                        <table class="chatbot-draft-table">
                            <thead><tr><th>Pilih</th><th>Mahasiswa</th><th>Periode / Nominal</th><th>Status</th></tr></thead>
                            <tbody>${duesRowsHtml}</tbody>
                        </table>
                    </div>
                </div>
                <div style="margin-top:10px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:6px; margin-bottom:4px;">
                        <strong style="font-size:11px; color:#0f172a;">2. Transaksi Mutasi Kas (${txRows.length} baris)</strong>
                        <span style="display:inline-flex; gap:6px;">
                            <button type="button" data-draft-id="${id}" data-target-name="df-tx-row-${id}" onclick="toggleDraftSectionChecks(this.dataset.draftId, this.dataset.targetName, true)" style="font-size:10px; color:#1d4ed8; background:none; border:none; padding:2px 4px; cursor:pointer; font-weight:600;">Pilih Semua</button>
                            <button type="button" data-draft-id="${id}" data-target-name="df-tx-row-${id}" onclick="toggleDraftSectionChecks(this.dataset.draftId, this.dataset.targetName, false)" style="font-size:10px; color:#475569; background:none; border:none; padding:2px 4px; cursor:pointer; font-weight:600;">Kosongkan</button>
                        </span>
                    </div>
                    <div class="chatbot-draft-table-wrap">
                        <table class="chatbot-draft-table">
                            <thead><tr><th>Pilih</th><th>Keterangan</th><th>Nominal</th><th>Status</th></tr></thead>
                            <tbody>${txRowsHtml}</tbody>
                        </table>
                    </div>
                </div>
            `;
        } else if (draft.kind === 'batch_transactions') {
            tableHeaders = '<th>Pilih</th><th>Keterangan</th><th>Nominal</th><th>Status</th>';
            rows.forEach(r => {
                const isReady = r.status === 'ready';
                const statusClass = 'is-' + r.status;
                const statusText = isReady ? 'Siap' : 'Error';
                tableRows += `
                    <tr>
                        <td><input type="checkbox" name="df-row-${id}" value="${Number(r.index)}" ${isReady ? 'checked' : 'disabled'} onchange="updateBatchConfirmLabel('${id}')"></td>
                        <td><strong>${escapeHtml(r.description)}</strong><br><span style="color:#475569;">${escapeHtml(r.type)} · ${escapeHtml(r.date)}</span></td>
                        <td style="white-space:nowrap;">${formatRupiahUi(r.amount)}</td>
                        <td><span class="chatbot-row-status ${statusClass}">${statusText}</span><div style="font-size:10px; color:#475569; margin-top:2px;">${escapeHtml(r.reason || '')}</div></td>
                    </tr>
                `;
            });
        } else {
            tableHeaders = '<th>Pilih</th><th>Nama & NPM (Bisa Diedit)</th><th>Role / Smt</th><th>Status</th>';
            rows.forEach(r => {
                const isReady = r.status === 'ready';
                const isSkip = r.status === 'skip';
                const statusClass = 'is-' + r.status;
                const statusText = isReady ? 'Siap' : (isSkip ? 'Lewati' : 'Error');
                const idxNum = Number(r.index);
                const cellIdentity = isSkip
                    ? `<strong>${escapeHtml(r.name)}</strong><br><span style="color:#475569;">${escapeHtml(r.npm)}</span>`
                    : `<input type="text" id="df-edit-name-${id}-${idxNum}" value="${escapeHtml(r.name)}" maxlength="100" aria-label="Edit nama baris ${idxNum + 1}" style="width:100%; min-width:110px; box-sizing:border-box; padding:3px 5px; margin-bottom:3px; border:1px solid #94a3b8; border-radius:5px; font-size:11px; color:#0f172a; background:#ffffff;">`
                      + `<input type="text" id="df-edit-npm-${id}-${idxNum}" value="${escapeHtml(r.npm)}" maxlength="30" aria-label="Edit NPM baris ${idxNum + 1}" style="width:100%; min-width:110px; box-sizing:border-box; padding:3px 5px; border:1px solid #94a3b8; border-radius:5px; font-size:10.5px; font-family:monospace; color:#0f172a; background:#ffffff;">`;
                tableRows += `
                    <tr>
                        <td><input type="checkbox" name="df-row-${id}" value="${idxNum}" ${isReady ? 'checked' : (isSkip ? 'disabled' : '')} onchange="updateBatchConfirmLabel('${id}')"></td>
                        <td>${cellIdentity}</td>
                        <td>${escapeHtml(r.role)}<br><span style="color:#475569;">${escapeHtml(r.semester)}</span></td>
                        <td><span class="chatbot-row-status ${statusClass}">${statusText}</span><div style="font-size:10px; color:#475569; margin-top:2px;">${escapeHtml(r.reason || '')}</div></td>
                    </tr>
                `;
            });
        }

        return `
            <div class="chatbot-draft-stats">
                <span class="chatbot-stat-pill is-ready">Siap: ${Number(stats.ready || 0)}</span>
                <span class="chatbot-stat-pill is-skip">Lewati: ${Number(stats.skip || 0)}</span>
                <span class="chatbot-stat-pill is-error">Error: ${Number(stats.error || 0)}</span>
            </div>
            <div class="chatbot-draft-table-wrap">
                <table class="chatbot-draft-table">
                    <thead><tr>${tableHeaders}</tr></thead>
                    <tbody>${tableRows}</tbody>
                </table>
            </div>
        `;
    }

    window.recalcSingleDuesTotal = function(draftId) {
        const draft = window._chatbotDraftStore[draftId];
        if (!draft) return;
        const checked = document.querySelectorAll(`input[name="df-weeks-${draftId}"]:checked`).length;
        const totalEl = document.getElementById('df-dues-total-' + draftId);
        if (totalEl) {
            totalEl.textContent = 'Estimasi Total: ' + formatRupiahUi(checked * Number(draft.dues_rate || CURRENT_DUES_RATE));
        }
    };

    window.onDraftStudentSelect = function(selectEl) {
        if (!selectEl) return;
        const draftId = selectEl.dataset.draftId || '';
        const rowIdx = selectEl.dataset.rowIdx || '';
        const targetInput = selectEl.dataset.targetInput || '';
        const cbId = targetInput.indexOf('dues') !== -1
            ? ('df-cb-dues-' + draftId + '-' + rowIdx)
            : ('df-cb-row-' + draftId + '-' + rowIdx);
        const cb = document.getElementById(cbId);
        const hasVal = Number(selectEl.value || 0) > 0;
        if (cb) {
            cb.disabled = !hasVal;
            cb.checked = hasVal;
        }
        updateBatchConfirmLabel(draftId);
    };

    window.toggleDraftSectionChecks = function(draftId, inputName, checked) {
        document.querySelectorAll(`input[name="${inputName}"]:not(:disabled)`).forEach(cb => {
            cb.checked = Boolean(checked);
        });
        updateBatchConfirmLabel(draftId);
    };

    window.updateBatchConfirmLabel = function(draftId) {
        const draft = window._chatbotDraftStore[draftId];
        let count = 0;
        if (draft && draft.kind === 'batch_combined_kas') {
            const dCount = document.querySelectorAll(`input[name="df-dues-row-${draftId}"]:checked`).length;
            const tCount = document.querySelectorAll(`input[name="df-tx-row-${draftId}"]:checked`).length;
            count = dCount + tCount;
        } else {
            count = document.querySelectorAll(`input[name="df-row-${draftId}"]:checked`).length;
        }
        const btn = document.getElementById('draft-confirm-btn-' + draftId);
        if (btn) {
            btn.disabled = count <= 0;
            btn.textContent = count > 0 ? ('Simpan ' + count + ' Baris Valid') : 'Pilih Minimal 1 Baris';
        }
    };

    function collectDraftPayloadFromCard(draftId) {
        const draft = window._chatbotDraftStore[draftId];
        if (!draft) return {};

        if (draft.kind === 'single_transaction') {
            return {
                type: document.getElementById('df-type-' + draftId)?.value || draft.data.type,
                amount: document.getElementById('df-amount-' + draftId)?.value || draft.data.amount,
                date: document.getElementById('df-date-' + draftId)?.value || draft.data.date,
                description: document.getElementById('df-desc-' + draftId)?.value || draft.data.description,
            };
        }

        if (draft.kind === 'single_dues') {
            const weeks = [];
            document.querySelectorAll(`input[name="df-weeks-${draftId}"]:checked`).forEach(cb => {
                weeks.push(Number(cb.value));
            });
            return {
                student_id: Number(document.getElementById('df-student-' + draftId)?.value || 0),
                month: Number(document.getElementById('df-month-' + draftId)?.value || draft.data.month),
                year: Number(document.getElementById('df-year-' + draftId)?.value || draft.data.year),
                weeks: weeks,
                date: draft.data.date,
            };
        }

        if (draft.kind === 'batch_combined_kas') {
            const selectedDues = [];
            const selectedTx = [];
            const studentOverrides = {};
            document.querySelectorAll(`input[name="df-dues-row-${draftId}"]:checked`).forEach(cb => {
                const idx = Number(cb.value);
                selectedDues.push(idx);
                const mapSel = document.getElementById(`df-map-student-${draftId}-${idx}`);
                if (mapSel && Number(mapSel.value || 0) > 0) {
                    studentOverrides[idx] = Number(mapSel.value);
                }
            });
            document.querySelectorAll(`input[name="df-tx-row-${draftId}"]:checked`).forEach(cb => {
                selectedTx.push(Number(cb.value));
            });
            return {
                selected_dues_indices: selectedDues,
                selected_tx_indices: selectedTx,
                student_overrides: studentOverrides,
            };
        }

        const selected = [];
        const editedRows = {};
        const studentOverrides = {};
        document.querySelectorAll(`input[name="df-row-${draftId}"]:checked`).forEach(cb => {
            const idx = Number(cb.value);
            selected.push(idx);
            if (draft.kind === 'batch_users') {
                const nameInp = document.getElementById(`df-edit-name-${draftId}-${idx}`);
                const npmInp = document.getElementById(`df-edit-npm-${draftId}-${idx}`);
                if (nameInp || npmInp) {
                    editedRows[idx] = {
                        name: nameInp ? nameInp.value.trim() : '',
                        npm: npmInp ? npmInp.value.trim() : '',
                    };
                }
            } else if (draft.kind === 'batch_dues') {
                const mapSel = document.getElementById(`df-map-student-${draftId}-${idx}`);
                if (mapSel && Number(mapSel.value || 0) > 0) {
                    studentOverrides[idx] = Number(mapSel.value);
                }
            }
        });
        if (draft.kind === 'batch_users') {
            return { selected_indices: selected, edited_rows: editedRows };
        }
        if (draft.kind === 'batch_dues') {
            return { selected_indices: selected, student_overrides: studentOverrides };
        }
        return { selected_indices: selected };
    }

    function setDraftCardControlsDisabled(draftId, disabled) {
        const card = document.getElementById('draft-card-' + draftId);
        if (!card) return;
        card.querySelectorAll('button, input, select').forEach(el => {
            el.disabled = disabled;
        });
    }

    window.confirmChatbotDocumentDraft = async function(draftId, btnEl, overridePayload) {
        const payload = overridePayload || collectDraftPayloadFromCard(draftId);
        if (btnEl) {
            btnEl.disabled = true;
            btnEl.textContent = 'Menyimpan...';
        }
        setDraftCardControlsDisabled(draftId, true);

        try {
            const res = await fetchWithCsrfRetry(CHATBOT_DRAFT_CONFIRM_BASE + '/' + encodeURIComponent(draftId) + '/confirm', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            });

            let data = null;
            try {
                data = await res.json();
            } catch (e) {
                data = { success: false, reply: 'Respons server tidak valid saat menyimpan draft.' };
            }

            if (res.ok && data && data.success) {
                if (btnEl) btnEl.textContent = 'Tersimpan';
                addAiMessage(data.reply);

                if (data.action_executed) {
                    broadcastClassDataSync();
                    if (typeof window.showToast === 'function') {
                        window.showToast('success', 'Data dari dokumen berhasil dicatat dan disinkronkan.', { title: 'Data Tersimpan' });
                    }
                    if (typeof window.syncPageQuietly === 'function') {
                        window.syncPageQuietly({ fromExternalTab: false });
                    }
                }
                return true;
            }

            const errMsg = (data && data.reply) || 'Gagal menyimpan draft. Periksa kembali isian Anda.';
            setDraftCardControlsDisabled(draftId, false);
            if (btnEl) {
                btnEl.disabled = false;
                btnEl.textContent = 'Konfirmasi & Simpan';
            }
            addAiMessage(errMsg);
            if (typeof window.showToast === 'function') {
                window.showToast('error', errMsg, { title: 'Validasi Draft Gagal' });
            }
            return false;
        } catch (err) {
            setDraftCardControlsDisabled(draftId, false);
            if (btnEl) {
                btnEl.disabled = false;
                btnEl.textContent = 'Konfirmasi & Simpan';
            }
            addAiMessage('Koneksi gagal saat menyimpan draft. Silakan coba klik Konfirmasi kembali.');
            return false;
        }
    };

    window.cancelChatbotDocumentDraft = async function(draftId, btnEl) {
        if (btnEl) btnEl.disabled = true;
        setDraftCardControlsDisabled(draftId, true);

        try {
            const res = await fetchWithCsrfRetry(CHATBOT_DRAFT_CONFIRM_BASE + '/' + encodeURIComponent(draftId) + '/cancel', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json',
                },
            });
            const data = await res.json().catch(() => null);
            addAiMessage((data && data.reply) || 'Draft dibatalkan. Tidak ada perubahan data.');
        } catch (err) {
            addAiMessage('Draft dibatalkan secara lokal.');
        }
    };

    // Drag-and-drop file handler onto chatbot panel
    (function initChatbotDropzone() {
        const panel = document.getElementById('chatbot-panel');
        const overlay = document.getElementById('chatbot-drop-overlay');
        if (!panel || !overlay) return;

        let dragDepth = 0;
        panel.addEventListener('dragenter', function(e) {
            if (!e.dataTransfer || !e.dataTransfer.types || !Array.from(e.dataTransfer.types).includes('Files')) return;
            e.preventDefault();
            dragDepth++;
            overlay.classList.add('is-active');
        });
        panel.addEventListener('dragover', function(e) {
            if (!e.dataTransfer || !e.dataTransfer.types || !Array.from(e.dataTransfer.types).includes('Files')) return;
            e.preventDefault();
        });
        panel.addEventListener('dragleave', function(e) {
            dragDepth = Math.max(0, dragDepth - 1);
            if (dragDepth === 0) overlay.classList.remove('is-active');
        });
        panel.addEventListener('drop', function(e) {
            e.preventDefault();
            dragDepth = 0;
            overlay.classList.remove('is-active');
            const files = e.dataTransfer && e.dataTransfer.files;
            if (files && files.length > 0) {
                stageChatbotFile(files[0]);
            }
        });
    })();

    // Pemindai kamera dokumen langsung
    function setLensStatus(message) {
        const textEl = document.getElementById('lens-status-text');
        const barEl = document.getElementById('lens-status-bar');
        if (textEl) {
            textEl.textContent = message;
        } else if (barEl) {
            barEl.textContent = message;
        }
        if (barEl) {
            barEl.classList.toggle('is-live', Boolean(lensAutoActive || lensRequestBusy));
        }
    }

    function stopLensStream() {
        stopLensAutoScan();
        if (lensStream) {
            lensStream.getTracks().forEach(track => {
                try { track.stop(); } catch (e) {}
            });
            lensStream = null;
        }
        lensTorchEnabled = false;
        const torchBtn = document.getElementById('lens-torch-btn');
        if (torchBtn) {
            torchBtn.style.display = 'none';
            torchBtn.classList.remove('is-active');
        }
    }

    async function startLensCamera() {
        stopLensStream();
        const video = document.getElementById('lens-video');
        const frozenImg = document.getElementById('lens-frozen-img');
        const fallback = document.getElementById('lens-fallback-box');
        const fallbackText = document.getElementById('lens-fallback-text');
        const reticle = document.getElementById('lens-reticle');
        const chips = document.getElementById('lens-overlay-chips');
        const liveControls = document.getElementById('lens-live-controls');
        const resultSheet = document.getElementById('lens-result-sheet');

        if (frozenImg) frozenImg.style.display = 'none';
        if (chips) { chips.innerHTML = ''; chips.classList.remove('is-visible'); }
        if (liveControls) liveControls.style.display = 'block';
        if (resultSheet) resultSheet.classList.remove('is-visible');
        if (fallback) fallback.classList.remove('is-visible');
        if (reticle) reticle.classList.remove('is-scanning');

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setLensStatus('Kamera tidak tersedia di browser ini');
            if (fallbackText) {
                fallbackText.textContent = 'Browser atau koneksi saat ini belum mendukung akses kamera langsung (pastikan menggunakan HTTPS atau localhost). Anda dapat memilih foto dokumen langsung dari galeri.';
            }
            if (fallback) fallback.classList.add('is-visible');
            return;
        }

        setLensStatus('Meminta izin kamera...');
        try {
            lensStream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: lensFacingMode },
                    width: { ideal: 1280 },
                    height: { ideal: 960 },
                },
                audio: false,
            });

            if (video) {
                video.srcObject = lensStream;
                video.style.display = 'block';
                await video.play().catch(() => {});
            }

            // Show torch control only when hardware reports torch capability.
            const track = lensStream.getVideoTracks()[0];
            if (track && typeof track.getCapabilities === 'function') {
                const caps = track.getCapabilities();
                const torchBtn = document.getElementById('lens-torch-btn');
                if (caps && caps.torch && torchBtn) {
                    torchBtn.style.display = 'inline-flex';
                }
            }

            setLensStatus('Arahkan dokumen ke dalam bingkai lalu klik Jepret & Baca atau aktifkan Pindai Otomatis');
        } catch (err) {
            setLensStatus('Kamera tidak dapat diakses');
            if (fallbackText) {
                const isDenied = err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError');
                fallbackText.textContent = isDenied
                    ? 'Izin kamera ditolak oleh pengguna atau browser. Izinkan kamera di pengaturan situs atau pilih foto langsung dari penyimpanan.'
                    : 'Perangkat kamera tidak ditemukan atau sedang digunakan aplikasi lain. Anda tetap dapat memilih foto nota atau berkas dari galeri.';
            }
            if (fallback) fallback.classList.add('is-visible');
        }
    }

    let lensDragX = 0;
    let lensDragY = 0;
    let lensPrevFocusEl = null;

    function applyLensDialogPosition(nextX, nextY) {
        const dialog = document.getElementById('lens-dialog-shell');
        if (!dialog) return;
        const rect = dialog.getBoundingClientRect();
        const curX = lensDragX;
        const curY = lensDragY;
        const baseLeft = rect.left - curX;
        const baseTop = rect.top - curY;
        const keepVisibleX = Math.min(96, rect.width * 0.45);
        const minX = (keepVisibleX - rect.width) - baseLeft;
        const maxX = (window.innerWidth - keepVisibleX) - baseLeft;
        const minY = 8 - baseTop;
        const maxY = (window.innerHeight - 64) - baseTop;

        lensDragX = Math.max(minX, Math.min(maxX, nextX));
        lensDragY = Math.max(minY, Math.min(maxY, nextY));
        dialog.style.transform = 'translate3d(' + lensDragX + 'px, ' + lensDragY + 'px, 0)';
    }

    function resetLensDialogPosition() {
        const dialog = document.getElementById('lens-dialog-shell');
        lensDragX = 0;
        lensDragY = 0;
        if (dialog) {
            dialog.style.transform = '';
            dialog.classList.remove('is-dragging');
        }
        const header = document.getElementById('lens-drag-header');
        if (header) header.classList.remove('is-dragging');
    }

    (function initLensDraggableAndFocusTrap() {
        const modal = document.getElementById('chatbot-lens-modal');
        const dialog = document.getElementById('lens-dialog-shell');
        const header = document.getElementById('lens-drag-header');
        const gripBtn = document.getElementById('lens-grip-btn');
        const noteInput = document.getElementById('lens-note-input');
        if (!modal || !dialog || !header) return;

        let dragging = false;
        let startX = 0;
        let startY = 0;
        let originX = 0;
        let originY = 0;

        header.addEventListener('pointerdown', function(e) {
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            if (e.target.closest('.lens-topbar-actions')) return;
            dragging = true;
            startX = e.clientX;
            startY = e.clientY;
            originX = lensDragX;
            originY = lensDragY;
            dialog.classList.add('is-dragging');
            header.classList.add('is-dragging');
            try { header.setPointerCapture(e.pointerId); } catch (err) {}
            e.preventDefault();
        });

        header.addEventListener('pointermove', function(e) {
            if (!dragging) return;
            applyLensDialogPosition(originX + (e.clientX - startX), originY + (e.clientY - startY));
        });

        function finishDrag(e) {
            if (!dragging) return;
            dragging = false;
            dialog.classList.remove('is-dragging');
            header.classList.remove('is-dragging');
            try { header.releasePointerCapture(e.pointerId); } catch (err) {}
        }

        header.addEventListener('pointerup', finishDrag);
        header.addEventListener('pointercancel', finishDrag);
        header.addEventListener('dblclick', function(e) {
            if (e.target.closest('.lens-topbar-actions')) return;
            resetLensDialogPosition();
        });

        // Keyboard fallback for dragging (Arrow keys move 24px, '0' resets to center)
        if (gripBtn) {
            gripBtn.addEventListener('keydown', function(e) {
                const step = e.shiftKey ? 48 : 24;
                if (e.key === 'ArrowLeft') { e.preventDefault(); applyLensDialogPosition(lensDragX - step, lensDragY); }
                else if (e.key === 'ArrowRight') { e.preventDefault(); applyLensDialogPosition(lensDragX + step, lensDragY); }
                else if (e.key === 'ArrowUp') { e.preventDefault(); applyLensDialogPosition(lensDragX, lensDragY - step); }
                else if (e.key === 'ArrowDown') { e.preventDefault(); applyLensDialogPosition(lensDragX, lensDragY + step); }
                else if (e.key === '0' || e.key === 'Home') { e.preventDefault(); resetLensDialogPosition(); }
            });
        }

        // Keep mobile on-screen keyboard from covering the note input
        if (noteInput) {
            noteInput.addEventListener('focus', function() {
                setTimeout(function() {
                    try { noteInput.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (err) {}
                }, 220);
            });
        }

        // Modal Tab focus trap (WCAG 2.1.2 / R-32)
        modal.addEventListener('keydown', function(e) {
            if (e.key !== 'Tab' || !modal.classList.contains('is-open')) return;
            const focusables = Array.prototype.slice.call(
                dialog.querySelectorAll('button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])')
            ).filter(function(el) {
                return el.offsetParent !== null && window.getComputedStyle(el).display !== 'none';
            });
            if (!focusables.length) return;
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        });

        window.addEventListener('resize', function() {
            if (modal.classList.contains('is-open') && (lensDragX !== 0 || lensDragY !== 0)) {
                applyLensDialogPosition(lensDragX, lensDragY);
            }
        });
    })();

    window.openChatbotLensModal = function() {
        const modal = document.getElementById('chatbot-lens-modal');
        if (!modal) return;
        lensPrevFocusEl = document.activeElement;
        lensActiveDraft = null;
        resetLensDialogPosition();
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        startLensCamera();
        setTimeout(() => {
            const closeBtn = document.getElementById('lens-close-btn');
            if (closeBtn) closeBtn.focus();
        }, 120);
    };

    window.closeChatbotLensModal = function() {
        stopLensStream();
        const modal = document.getElementById('chatbot-lens-modal');
        if (modal) modal.classList.remove('is-open');
        resetLensDialogPosition();
        document.body.style.overflow = '';
        if (lensPrevFocusEl && typeof lensPrevFocusEl.focus === 'function') {
            try { lensPrevFocusEl.focus(); } catch (err) {}
        }
        lensPrevFocusEl = null;
    };

    window.switchLensCamera = function() {
        lensFacingMode = lensFacingMode === 'environment' ? 'user' : 'environment';
        startLensCamera();
    };

    window.toggleLensTorch = async function() {
        if (!lensStream) return;
        const track = lensStream.getVideoTracks()[0];
        if (!track || typeof track.applyConstraints !== 'function') return;
        try {
            lensTorchEnabled = !lensTorchEnabled;
            await track.applyConstraints({ advanced: [{ torch: lensTorchEnabled }] });
            const btn = document.getElementById('lens-torch-btn');
            if (btn) btn.classList.toggle('is-active', lensTorchEnabled);
        } catch (err) {
            lensTorchEnabled = false;
        }
    };

    window.pickFileFromLensFallback = function() {
        closeChatbotLensModal();
        if (!chatbotIsOpen) openChatbotPanel(false);
        triggerChatbotFilePicker();
    };

    function stopLensAutoScan() {
        lensAutoActive = false;
        lensLastMotionFrame = null;
        if (lensAutoTimer) {
            clearInterval(lensAutoTimer);
            lensAutoTimer = null;
        }
        const autoBtn = document.getElementById('lens-auto-btn');
        const reticle = document.getElementById('lens-reticle');
        if (autoBtn) {
            autoBtn.setAttribute('aria-pressed', 'false');
            autoBtn.classList.remove('is-auto-on');
            autoBtn.textContent = 'Pindai Otomatis';
        }
        if (reticle && !lensRequestBusy) {
            reticle.classList.remove('is-scanning');
        }
    }

    function isLensFrameSteady(video) {
        const mCanvas = document.getElementById('lens-motion-canvas');
        if (!mCanvas || !video || video.videoWidth < 64) return true;
        const ctx = mCanvas.getContext('2d', { willReadFrequently: true });
        if (!ctx) return true;
        ctx.drawImage(video, 0, 0, 64, 48);
        const current = ctx.getImageData(0, 0, 64, 48).data;
        if (!lensLastMotionFrame) {
            lensLastMotionFrame = new Uint8ClampedArray(current);
            return true;
        }
        let diffSum = 0;
        for (let i = 0; i < current.length; i += 16) {
            diffSum += Math.abs(current[i] - lensLastMotionFrame[i]);
        }
        const avgDiff = diffSum / (current.length / 16);
        lensLastMotionFrame = new Uint8ClampedArray(current);
        return avgDiff < 18;
    }

    window.toggleLensAutoScan = function() {
        if (!lensStream) {
            setLensStatus('Aktifkan kamera terlebih dahulu atau pilih dari Galeri');
            return;
        }
        if (lensAutoActive) {
            stopLensAutoScan();
            setLensStatus('Pindai otomatis dijeda. Klik Jepret & Baca atau nyalakan kembali.');
            return;
        }
        lensAutoActive = true;
        const autoBtn = document.getElementById('lens-auto-btn');
        const reticle = document.getElementById('lens-reticle');
        if (autoBtn) {
            autoBtn.setAttribute('aria-pressed', 'true');
            autoBtn.classList.add('is-auto-on');
            autoBtn.textContent = 'Jeda Otomatis';
        }
        if (reticle) reticle.classList.add('is-scanning');
        setLensStatus('Pindai otomatis aktif: tahan kamera stabil pada dokumen...');

        lensAutoTimer = setInterval(() => {
            if (!lensAutoActive || lensRequestBusy || lensActiveDraft) return;
            const video = document.getElementById('lens-video');
            if (!video || video.readyState < 2) return;
            if (!isLensFrameSteady(video)) {
                setLensStatus('Kamera masih bergerak, tahan stabil sebentar...');
                return;
            }
            sendLensFrameToValidator('auto');
        }, 3500);
    };

    window.captureLensManual = function() {
        if (!lensStream) {
            pickFileFromLensFallback();
            return;
        }
        sendLensFrameToValidator('manual');
    };

    function snapshotLensVideoDataUrl(mode) {
        const video = document.getElementById('lens-video');
        const canvas = document.getElementById('lens-capture-canvas');
        if (!video || !canvas || video.videoWidth < 64) return null;

        const maxDim = mode === 'manual' ? 1920 : 1280;
        const quality = mode === 'manual' ? 0.92 : 0.84;
        const scale = Math.min(1, maxDim / Math.max(video.videoWidth, video.videoHeight));
        canvas.width = Math.max(64, Math.round(video.videoWidth * scale));
        canvas.height = Math.max(64, Math.round(video.videoHeight * scale));
        const ctx = canvas.getContext('2d');
        if (!ctx) return null;
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        return canvas.toDataURL('image/jpeg', quality);
    }

    async function sendLensFrameToValidator(mode) {
        if (lensRequestBusy) return;
        const dataUrl = snapshotLensVideoDataUrl(mode);
        if (!dataUrl) {
            setLensStatus('Frame kamera belum siap. Tunggu 1 detik lalu coba lagi.');
            return;
        }

        lensRequestBusy = true;
        const captureBtn = document.getElementById('lens-capture-btn');
        const reticle = document.getElementById('lens-reticle');
        if (captureBtn) captureBtn.disabled = true;
        if (reticle) reticle.classList.add('is-scanning');
        setLensStatus('Memverifikasi dan membaca dokumen...');

        try {
            const note = document.getElementById('lens-note-input')?.value.trim() || '';
            const res = await fetchWithCsrfRetry(CHATBOT_LENS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    image_data: dataUrl,
                    note: note,
                    mode: mode,
                }),
            });

            const data = await res.json().catch(() => null);

            if (res.ok && data && data.detected && data.draft) {
                stopLensAutoScan();
                showLensDetectedResult(data.draft, dataUrl);
                return;
            }

            if (mode === 'auto' && data && data.success && !data.detected) {
                setLensStatus(data.hint || 'Mencari dokumen valid di bingkai...');
                return;
            }

            const errMsg = (data && data.reply) || 'Dokumen belum terbaca jelas. Coba dekatkan kamera dan pastikan pencahayaan cukup.';
            setLensStatus(errMsg);
            if (mode === 'manual' && typeof window.showToast === 'function') {
                window.showToast('warning', errMsg, { title: 'Validasi Kamera' });
            }
        } catch (err) {
            setLensStatus('Koneksi ke server gagal saat memindai. Periksa internet Anda.');
        } finally {
            lensRequestBusy = false;
            if (captureBtn) captureBtn.disabled = false;
            if (reticle && !lensAutoActive) reticle.classList.remove('is-scanning');
        }
    }

    function showLensDetectedResult(draft, snapshotDataUrl) {
        lensActiveDraft = draft;
        window._chatbotDraftStore[draft.draft_id] = draft;

        const video = document.getElementById('lens-video');
        const frozenImg = document.getElementById('lens-frozen-img');
        const reticle = document.getElementById('lens-reticle');
        const chipsEl = document.getElementById('lens-overlay-chips');
        const liveControls = document.getElementById('lens-live-controls');
        const resultSheet = document.getElementById('lens-result-sheet');
        const summaryEl = document.getElementById('lens-result-summary');
        const warnEl = document.getElementById('lens-result-warnings');
        const confirmBtn = document.getElementById('lens-quick-confirm-btn');

        if (video) video.style.display = 'none';
        if (frozenImg) {
            frozenImg.src = snapshotDataUrl;
            frozenImg.style.display = 'block';
        }
        if (reticle) reticle.classList.remove('is-scanning');
        setLensStatus('Dokumen berhasil diverifikasi');

        if (chipsEl) {
            const highlights = Array.isArray(draft.lens_highlights) && draft.lens_highlights.length > 0
                ? draft.lens_highlights
                : buildFallbackHighlights(draft);
            chipsEl.innerHTML = highlights.map(ch =>
                `<span class="lens-chip"><strong>${escapeHtml(ch.label)}:</strong>${escapeHtml(ch.value)}</span>`
            ).join('');
            chipsEl.classList.toggle('is-visible', highlights.length > 0);
        }

        if (summaryEl) {
            summaryEl.innerHTML = `<strong style="color:#0f172a;">${escapeHtml(draft.title)}</strong><div style="margin-top:4px; color:#334155;">${escapeHtml(draft.summary || '')}</div>`;
        }

        if (warnEl) {
            if (Array.isArray(draft.warnings) && draft.warnings.length > 0) {
                warnEl.innerHTML = draft.warnings.map(w => '<div>• ' + escapeHtml(w) + '</div>').join('');
                warnEl.style.display = 'block';
            } else {
                warnEl.style.display = 'none';
            }
        }

        if (confirmBtn) {
            const needsManualPick = (draft.kind === 'single_dues' && !draft.data?.student_id)
                || (draft.stats && Number(draft.stats.ready || 0) <= 0);
            confirmBtn.disabled = needsManualPick;
            confirmBtn.textContent = needsManualPick
                ? 'Lengkapi Data via Edit di Chat'
                : 'Konfirmasi & Simpan ke Database';
        }

        if (liveControls) liveControls.style.display = 'none';
        if (resultSheet) resultSheet.classList.add('is-visible');
    }

    function buildFallbackHighlights(draft) {
        const list = [];
        if (draft.kind === 'single_transaction' && draft.data) {
            list.push({ label: 'Jenis', value: draft.data.type === 'pemasukan' ? 'Pemasukan' : 'Pengeluaran' });
            list.push({ label: 'Nominal', value: formatRupiahUi(draft.data.amount) });
            if (draft.data.date) list.push({ label: 'Tanggal', value: draft.data.date });
        } else if (draft.kind === 'single_dues' && draft.data) {
            list.push({ label: 'Mahasiswa', value: draft.data.student_name || 'Pilih manual' });
            list.push({ label: 'Nominal', value: formatRupiahUi(draft.data.calculated_amount) });
        } else if (draft.stats) {
            list.push({ label: 'Baris Siap', value: String(draft.stats.ready || 0) + ' dari ' + String(draft.stats.total || 0) });
        }
        return list;
    }

    window.confirmLensDraftDirectly = async function() {
        if (!lensActiveDraft) return;
        const draft = lensActiveDraft;
        const btn = document.getElementById('lens-quick-confirm-btn');

        let payload = {};
        if (draft.kind === 'single_transaction') {
            payload = {
                type: draft.data.type,
                amount: draft.data.amount,
                date: draft.data.date,
                description: draft.data.description,
            };
        } else if (draft.kind === 'single_dues') {
            payload = {
                student_id: draft.data.student_id,
                month: draft.data.month,
                year: draft.data.year,
                weeks: draft.data.weeks,
                date: draft.data.date,
            };
        } else if (draft.kind === 'batch_combined_kas') {
            payload = {
                selected_dues_indices: Array.isArray(draft.dues_rows)
                    ? draft.dues_rows.filter(r => r.status === 'ready').map(r => r.index)
                    : [],
                selected_tx_indices: Array.isArray(draft.tx_rows)
                    ? draft.tx_rows.filter(r => r.status === 'ready' && r.default_checked !== false).map(r => r.index)
                    : [],
            };
        } else if (Array.isArray(draft.rows)) {
            payload = {
                selected_indices: draft.rows.filter(r => r.status === 'ready').map(r => r.index),
            };
        }

        if (!chatbotIsOpen) openChatbotPanel(false);
        addUserMessage('Memindai dokumen melalui kamera langsung');
        const ok = await confirmChatbotDocumentDraft(draft.draft_id, btn, payload);
        if (ok) {
            lensActiveDraft = null;
            closeChatbotLensModal();
        }
    };

    window.moveLensDraftToChat = function() {
        if (!lensActiveDraft) return;
        const draft = lensActiveDraft;
        lensActiveDraft = null;
        closeChatbotLensModal();
        if (!chatbotIsOpen) openChatbotPanel(false);
        addUserMessage('Memindai dokumen melalui kamera langsung');
        renderDocumentDraftMessage(draft);
    };

    window.resumeLensScanning = async function(cancelCurrent) {
        if (cancelCurrent && lensActiveDraft) {
            const oldId = lensActiveDraft.draft_id;
            lensActiveDraft = null;
            fetchWithCsrfRetry(CHATBOT_DRAFT_CONFIRM_BASE + '/' + encodeURIComponent(oldId) + '/cancel', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': getCsrfToken(), 'Accept': 'application/json' },
            }).catch(() => {});
        }
        const video = document.getElementById('lens-video');
        const frozenImg = document.getElementById('lens-frozen-img');
        const chips = document.getElementById('lens-overlay-chips');
        const liveControls = document.getElementById('lens-live-controls');
        const resultSheet = document.getElementById('lens-result-sheet');

        if (frozenImg) frozenImg.style.display = 'none';
        if (video) video.style.display = 'block';
        if (chips) { chips.innerHTML = ''; chips.classList.remove('is-visible'); }
        if (resultSheet) resultSheet.classList.remove('is-visible');
        if (liveControls) liveControls.style.display = 'block';
        setLensStatus('Arahkan dokumen ke dalam bingkai lalu klik Jepret & Baca atau aktifkan Pindai Otomatis');
    };
    @endif
</script>
@endif

