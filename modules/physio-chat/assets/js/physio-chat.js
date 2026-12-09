/**
 * Client Script: Digital Fysio Advisor Chat Module
 * Handles chat messaging, card rendering, Exorlive/YouTube modal playback, and clinical notes.
 */

(function() {
    'use strict';

    const restUrl = (window.gaePhysioData && window.gaePhysioData.restUrl) || window.fysioRestUrl || '/wp-json/gae/v1/physio/chat';
    let chatHistory = [];
    let messageCount = 0;

    let currentProgram = null;
    let activeTabIndex = 0;
    let cardIdCounter = 0;
    let hintTimeoutId = null;
    let typingTimers = [];
    let isSending = false;
    let lastUserMessage = '';

    window.modalDataStore = [];
    let copyStore = [];

    function escHtml(s) {
        if (s === undefined || s === null) return '';
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function isSafeUrl(url) {
        if (!url) return false;
        const val = String(url).trim();
        return /^https?:\/\//i.test(val) && !/["'<>`\s\\]/.test(val);
    }

    function renderSafeMarkdown(rawText, options) {
        if (!rawText) return '';
        const isDark = Boolean(options && options.dark);
        const darkCls = isDark ? ' fysio-md--dark' : '';
        const linkTokens = [];
        const withTokens = String(rawText).replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)(\{sponsored\})?/gi, function(_, label, url, sponsoredFlag) {
            if (!isSafeUrl(url)) {
                return label;
            }
            const idx = linkTokens.length;
            linkTokens.push({ label: label, url: url.trim(), sponsored: Boolean(sponsoredFlag) });
            return '%%FYSIO_LINK_' + idx + '%%';
        });

        function formatInline(escapedText) {
            let out = escapedText
                .replace(/\*\*(.+?)\*\*/g, '<strong style="color: ' + (isDark ? '#ffffff' : '#1A2A3A') + ' !important; font-weight: 700 !important;">$1</strong>')
                .replace(/\*/g, '');
            linkTokens.forEach(function(tok, idx) {
                const linkColor = isDark ? '#7ee7c6' : '#0A2558';
                const relAttr = tok.sponsored ? 'noopener nofollow sponsored' : 'noopener noreferrer';
                const sponsoredTag = tok.sponsored ? '<span class="fysio-inline-sponsored">(sponset lenke)</span>' : '';
                const anchor = '<a href="' + escHtml(tok.url) + '" target="_blank" rel="' + relAttr + '" style="color: ' + linkColor + '; text-decoration: underline; font-weight: 600;">' + escHtml(tok.label) + '</a>' + sponsoredTag;
                out = out.split('%%FYSIO_LINK_' + idx + '%%').join(anchor);
            });
            return out;
        }

        const safeLines = escHtml(withTokens).replace(/\r\n?/g, '\n').split('\n');
        const htmlParts = [];
        let listType = '';
        let listItems = [];
        let paraLines = [];

        function flushList() {
            if (!listType || listItems.length === 0) return;
            const cls = listType === 'ol' ? 'fysio-md-ol' : 'fysio-md-ul';
            htmlParts.push('<' + listType + ' class="' + cls + darkCls + '">' + listItems.join('') + '</' + listType + '>');
            listType = '';
            listItems = [];
        }

        function flushPara() {
            if (paraLines.length === 0) return;
            htmlParts.push('<p class="fysio-md-p' + darkCls + '">' + paraLines.join('<br>') + '</p>');
            paraLines = [];
        }

        safeLines.forEach(function(rawLine) {
            const line = rawLine.trim();
            if (line === '') {
                flushList();
                flushPara();
                return;
            }
            let m;
            if ((m = /^###\s+(.+)$/.exec(line))) {
                flushList();
                flushPara();
                htmlParts.push('<h4 class="fysio-md-h3' + darkCls + '">' + formatInline(m[1]) + '</h4>');
            } else if ((m = /^##\s+(.+)$/.exec(line))) {
                flushList();
                flushPara();
                htmlParts.push('<h3 class="fysio-md-h2' + darkCls + '">' + formatInline(m[1]) + '</h3>');
            } else if ((m = /^(?:[-•*]|\u2022)\s+(.+)$/.exec(line))) {
                flushPara();
                if (listType && listType !== 'ul') flushList();
                listType = 'ul';
                listItems.push('<li>' + formatInline(m[1]) + '</li>');
            } else if ((m = /^\d+[.)]\s+(.+)$/.exec(line))) {
                flushPara();
                if (listType && listType !== 'ol') flushList();
                listType = 'ol';
                listItems.push('<li>' + formatInline(m[1]) + '</li>');
            } else {
                flushList();
                paraLines.push(formatInline(line));
            }
        });

        flushList();
        flushPara();
        return htmlParts.join('');
    }

    function formatPlainCopyText(rawText) {
        if (!rawText) return '';
        return String(rawText)
            .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)(\{sponsored\})?/gi, function(_, label, url, sponsored) {
                return sponsored ? label + ' (' + url + ') (sponset lenke)' : label + ' (' + url + ')';
            })
            .replace(/^#{1,4}\s+/gm, '')
            .replace(/\*\*(.+?)\*\*/g, '$1')
            .trim();
    }

    function markCopySuccess(btn) {
        if (!btn) return;
        btn.classList.add('is-copied');
        btn.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i><span>Kopiert</span>';
        setTimeout(() => {
            btn.classList.remove('is-copied');
            btn.innerHTML = '<i class="fa-regular fa-copy" aria-hidden="true"></i><span>Kopier</span>';
        }, 1800);
    }

    function fallbackCopyText(text, btn) {
        try {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            markCopySuccess(btn);
        } catch(e) {}
    }

    function copyToClipboard(text, btn) {
        if (!text) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(() => markCopySuccess(btn)).catch(() => fallbackCopyText(text, btn));
        } else {
            fallbackCopyText(text, btn);
        }
    }

    function saveSession() {
        try {
            localStorage.setItem('fysio_chat_session', JSON.stringify({
                history: chatHistory,
                count: messageCount,
                timestamp: new Date().getTime()
            }));
        } catch(e) { }
    }

    function loadSession() {
        try {
            const saved = localStorage.getItem('fysio_chat_session');
            if (saved) {
                const sessionData = JSON.parse(saved);
                if (new Date().getTime() - sessionData.timestamp < 2 * 60 * 60 * 1000) {
                    chatHistory = sessionData.history || [];
                    messageCount = sessionData.count || 0;
                    return true;
                } else {
                    clearSession();
                }
            }
        } catch(e) { }
        return false;
    }

    function clearSession() {
        try {
            localStorage.removeItem('fysio_chat_session');
        } catch(e) {}
        chatHistory = [];
        messageCount = 0;
    }

    let resetConfirmTimer = null;

    function cancelResetConfirm() {
        if (resetConfirmTimer) {
            clearTimeout(resetConfirmTimer);
            resetConfirmTimer = null;
        }
        const btn = document.getElementById('fysio-new-chat-btn');
        if (!btn) return;
        btn.dataset.confirmPending = 'false';
        btn.classList.remove('is-confirming');
        const label = btn.querySelector('.fysio-header-btn__label');
        if (label) label.textContent = 'Ny samtale';
    }

    function syncScrollChrome() {
        const scrollAreaEl = document.getElementById('fysio-chat-scroll');
        const chatHeader = document.getElementById('fysio-chat-header');
        const scrollBottomBtn = document.getElementById('fysio-scroll-bottom-btn');
        const msgContainer = document.getElementById('fysio-message-container');
        if (!scrollAreaEl) return;

        if (chatHeader) {
            chatHeader.classList.toggle('is-scrolled', scrollAreaEl.scrollTop > 4);
        }
        if (scrollBottomBtn) {
            const hasMessages = Boolean((msgContainer && msgContainer.children.length > 0) || chatHistory.length > 0);
            const distFromBottom = scrollAreaEl.scrollHeight - scrollAreaEl.scrollTop - scrollAreaEl.clientHeight;
            scrollBottomBtn.classList.toggle('is-visible', hasMessages && distFromBottom > 180);
        }
    }

    function updateNewChatBtnState() {
        const msgContainer = document.getElementById('fysio-message-container');
        const hasMessages = Boolean((msgContainer && msgContainer.children.length > 0) || chatHistory.length > 0);

        const appContainer = document.querySelector('.fysio-app-container');
        if (appContainer) {
            appContainer.classList.toggle('has-messages', hasMessages);
        }

        const btn = document.getElementById('fysio-new-chat-btn');
        if (btn) {
            btn.classList.toggle('is-empty', !hasMessages);
            if (!hasMessages) {
                cancelResetConfirm();
            }
        }
    }

    window.fysioSoftReset = function() {
        cancelResetConfirm();
        clearSession();
        lastUserMessage = '';
        window.modalDataStore = [];
        copyStore = [];

        const msgContainer = document.getElementById('fysio-message-container');
        if (msgContainer) msgContainer.innerHTML = '';

        const greeting = document.getElementById('default-greeting');
        if (greeting) greeting.style.removeProperty('display');

        const qr = document.getElementById('quick-replies');
        if (qr) qr.style.removeProperty('display');

        const scroller = document.getElementById('fysio-chat-scroll');
        if (scroller) scroller.scrollTo({ top: 0, behavior: 'smooth' });

        const scrollBottomBtn = document.getElementById('fysio-scroll-bottom-btn');
        if (scrollBottomBtn) scrollBottomBtn.classList.remove('is-visible');

        updateNewChatBtnState();
        syncScrollChrome();
    };

    function parseInstructionSteps(desc) {
        if (!desc) return [];
        let lines = String(desc).split(/\r\n|\r|\n/).map(l => l.trim()).filter(l => l.length > 0);
        if (lines.length === 1 && lines[0].length > 45) {
            const sentences = lines[0].split(/(?<=[.!?])\s+(?=[A-ZÆØÅ0-9])/u).map(s => s.trim()).filter(s => s.length > 0);
            if (sentences.length > 1) {
                lines = sentences;
            }
        }
        return lines
            .map(line => line.replace(/^[-*•\d\.]+\s*/u, '').trim())
            .filter(line => line.length > 0);
    }

    function renderNumberedSteps(desc) {
        const steps = parseInstructionSteps(desc);
        if (steps.length === 0) return '';
        let html = '<ol class="fysio-m3-steps">';
        steps.forEach((stepText, idx) => {
            const formatted = escHtml(stepText).replace(/\*\*(.*?)\*\*/g, '<strong style="color: #0C2340 !important; font-weight: 700 !important;">$1</strong>');
            html += `<li class="fysio-m3-step"><span class="fysio-m3-step-num">${idx + 1}</span><span class="fysio-m3-step-text">${formatted}</span></li>`;
        });
        html += '</ol>';
        return html;
    }

    window.openSmartModal = function(programData) {
        if (!programData || typeof programData !== 'object' || (!programData.ovelser && !programData.tittel)) {
            addUserMessage("Dette programmet er ikke lenger tilgjengelig. Send meldingen på nytt for å regenerere det.", false);
            return;
        }

        currentProgram = programData;
        activeTabIndex = 0;

        const hovedTittel = document.getElementById('modal-hoved-tittel');
        if (hovedTittel) hovedTittel.innerText = programData.hovedtittel || "Klinisk protokoll";

        const underTittel = document.getElementById('modal-undertittel');
        if (underTittel) underTittel.innerText = programData.tittel || programData.fase_navn || "Treningsprogram";

        if (programData.ovelser && Array.isArray(programData.ovelser)) {
            programData.ovelser = programData.ovelser.map(o => typeof o === 'string' ? { navn: o, beskrivelse: '' } : o);
        } else {
            programData.ovelser = [];
        }

        const tabsContainer = document.getElementById('modal-tabs-container');
        if (tabsContainer) {
            if (programData.ovelser.length <= 1) {
                tabsContainer.style.display = 'none';
            } else {
                tabsContainer.style.display = 'block';
                renderTabs();
            }
        }

        if (programData.ovelser.length > 0) renderActiveExercise();
        generatePrintView(programData);

        const overlay = document.getElementById('fysio-modal-overlay');
        if (overlay) overlay.classList.remove('hidden');
    };

    window.closeModal = function() {
        const player = document.getElementById('modal-video-player');
        if (player) player.innerHTML = '';

        const overlay = document.getElementById('fysio-modal-overlay');
        if (overlay) overlay.classList.add('hidden');

        if (hintTimeoutId) clearTimeout(hintTimeoutId);
    };

    function generatePrintView(programData) {
        const container = document.getElementById('print-container');
        if (!container) return;

        let title = programData.tittel || programData.fase_navn || "Treningsprogram";
        let subtitle = programData.hovedtittel || 'Klinisk protokoll';
        let html = `<div class="print-header"><div><div class="print-meta-title">${escHtml(subtitle)}</div><h1 class="print-main-title">${escHtml(title)}</h1></div><div class="print-logo"><span style="color:#00A878 !important;">fysio</span>nett</div></div>`;

        if (programData.ovelser) {
            programData.ovelser.forEach((ovelse, index) => {
                let desc = ovelse.beskrivelse || ovelse.fokus || "";
                let formatertBeskrivelse = renderNumberedSteps(desc) || escHtml(desc).replace(/\n/g, '<br>');
                let rationaleHtml = ovelse.begrunnelse ? `<div style="margin-top:8px; font-size:13px; color:#0f766e;"><strong>Hvorfor denne øvelsen:</strong> ${renderSafeMarkdown(String(ovelse.begrunnelse).trim())}</div>` : '';
                let eqHtml = '';
                if (Array.isArray(ovelse.equipment_details) && ovelse.equipment_details.length > 0) {
                    const eqLines = ovelse.equipment_details.map(eq => {
                        const t = escHtml(eq.title || '');
                        const alt = eq.free_alt ? ' (Gratis alternativ hjemme: ' + escHtml(eq.free_alt) + ')' : '';
                        return t + alt;
                    }).filter(Boolean);
                    if (eqLines.length > 0) {
                        eqHtml = `<div style="margin-top:6px; font-size:12px; color:#475569;"><strong>Utstyr:</strong> ${eqLines.join(' • ')}</div>`;
                    }
                }
                html += `<div class="print-exercise"><div class="print-ex-header"><h3 class="print-ex-title">${index + 1}. ${escHtml(ovelse.navn)}</h3>${ovelse.reps ? `<span class="print-ex-reps">${escHtml(ovelse.reps)}</span>` : ''}</div><div class="print-ex-desc">${formatertBeskrivelse}${rationaleHtml}${eqHtml}</div></div>`;
            });
        }
        html += `<div class="print-footer">Generert av Digital Fysio • Gear Engine</div>`;
        container.innerHTML = html;
    }

    window.printClinicalNote = function(noteId) {
        const noteEl = document.getElementById(noteId);
        if (!noteEl) return;
        const printContainer = document.getElementById('print-container');
        if (!printContainer) return;

        let html = `<div class="print-header"><div><div class="print-meta-title">Klinisk Notat</div><h1 class="print-main-title">Triage & Vurdering</h1></div><div class="print-logo"><span style="color:#00A878 !important;">fysio</span>nett</div></div><div style="font-family: var(--ge-font-family, 'Inter', sans-serif); color: #1f2937; max-width: 800px; margin: 0 auto;">${noteEl.innerHTML}</div><div class="print-footer">Autogenerert utskrift fra Digital Fysio • Gear Engine</div>`;
        printContainer.innerHTML = html;
        printContainer.querySelectorAll('.hidden').forEach(el => el.classList.remove('hidden'));
        window.print();
    };

    function renderTabs() {
        const tabsDiv = document.getElementById('modal-tabs');
        if (!tabsDiv || !currentProgram || !currentProgram.ovelser) return;
        tabsDiv.innerHTML = '';
        currentProgram.ovelser.forEach((ovelse, index) => {
            const isActive = index === activeTabIndex;
            const btn = document.createElement('button');
            const baseClass = "px-5 py-2.5 rounded-full whitespace-nowrap text-[13px] tracking-wide font-bold transition-colors cursor-pointer shadow-sm fysio-modal-tab ";
            btn.className = baseClass + (isActive ? 'fysio-modal-tab-active' : 'fysio-modal-tab-inactive');
            btn.innerText = `Øvelse ${index + 1}`;
            btn.onclick = () => { activeTabIndex = index; renderTabs(); renderActiveExercise(); };
            tabsDiv.appendChild(btn);
        });
    }

    function renderActiveExercise() {
        if (!currentProgram || !currentProgram.ovelser) return;
        const ovelse = currentProgram.ovelser[activeTabIndex];
        if (!ovelse) return;

        const titleEl = document.getElementById('modal-ex-title');
        if (titleEl) titleEl.innerText = ovelse.navn || `Øvelse ${activeTabIndex + 1}`;

        const stepEl = document.getElementById('modal-step-indicator');
        if (stepEl) stepEl.innerText = `${activeTabIndex + 1}/${currentProgram.ovelser.length}`;

        const progressFill = document.getElementById('modal-progress-fill');
        if (progressFill && currentProgram.ovelser.length > 0) {
            const pct = Math.round(((activeTabIndex + 1) / currentProgram.ovelser.length) * 100);
            progressFill.style.width = pct + '%';
        }

        const contentArea = document.getElementById('modal-content-area');
        if (contentArea) contentArea.scrollTop = 0;

        const descEl = document.getElementById('modal-ex-desc');
        if (descEl) descEl.innerHTML = renderNumberedSteps(ovelse.beskrivelse);

        const rationaleContainer = document.getElementById('modal-ex-rationale-container');
        const rationaleText = document.getElementById('modal-ex-rationale-text');
        if (rationaleContainer && rationaleText) {
            if (ovelse.begrunnelse && String(ovelse.begrunnelse).trim() !== '') {
                rationaleText.innerHTML = renderSafeMarkdown(String(ovelse.begrunnelse).trim());
                rationaleContainer.classList.remove('hidden');
            } else {
                rationaleText.innerHTML = '';
                rationaleContainer.classList.add('hidden');
            }
        }

        const eqContainer = document.getElementById('modal-ex-equipment-container');
        const eqList = document.getElementById('modal-ex-equipment-list');
        if (eqContainer && eqList) {
            const details = Array.isArray(ovelse.equipment_details) ? ovelse.equipment_details : [];
            if (details.length > 0) {
                eqList.innerHTML = details.map(eq => {
                    const eqTitle = escHtml(eq.title || '');
                    const freeAlt = eq.free_alt ? `<div class="fysio-eq-free">Gratis hjemmealternativ: ${escHtml(eq.free_alt)}</div>` : '';
                    const pickerLink = (eq.picker_url && isSafeUrl(eq.picker_url) && eq.picker_label)
                        ? `<a class="fysio-eq-link" href="${escHtml(eq.picker_url)}" target="_blank" rel="noopener">${escHtml(eq.picker_label)} →</a>`
                        : '';
                    return `<div class="fysio-eq-item"><div class="fysio-eq-title">${eqTitle}</div>${freeAlt}${pickerLink}</div>`;
                }).join('');
                eqContainer.classList.remove('hidden');
            } else {
                eqList.innerHTML = '';
                eqContainer.classList.add('hidden');
            }
        }

        const phaseContainer = document.getElementById('modal-ex-phase-container');
        const ekstraTekst = ovelse.kriterier || ovelse.kriterie || ovelse.maal || ovelse.mål || ovelse.fokus || null;

        if (phaseContainer) {
            if (ekstraTekst) {
                phaseContainer.style.setProperty('display', 'block', 'important');
                const isKriterie = ovelse.kriterier || ovelse.kriterie;
                const ikon = isKriterie ? '<i class="fa-solid fa-check-double text-[#00A878]"></i>' : '<i class="fa-solid fa-bullseye text-[#00A878]"></i>';
                const tittelTekst = isKriterie ? "Kriterier for neste fase" : (ovelse.maal || ovelse.mål ? "Mål for øvelsen" : "Fokusområde");

                const pt = document.getElementById('modal-ex-phase-title');
                if (pt) pt.innerHTML = `${ikon} ${tittelTekst}`;
                const ptxt = document.getElementById('modal-ex-phase-text');
                if (ptxt) ptxt.innerHTML = renderSafeMarkdown(String(ekstraTekst).trim());
            } else {
                phaseContainer.style.setProperty('display', 'none', 'important');
            }
        }

        const repsContainer = document.getElementById('modal-ex-reps-container');
        const repEl = document.getElementById('modal-ex-reps');
        const metaPillsEl = document.getElementById('modal-ex-meta-pills');
        const hasReps = Boolean(ovelse.reps && String(ovelse.reps).trim() !== '');
        const hasRole = Boolean(ovelse.role_label && String(ovelse.role_label).trim() !== '');
        const equipList = Array.isArray(ovelse.equipment) ? ovelse.equipment.filter(item => item && String(item).trim() !== '') : [];

        if (repEl) {
            if (hasReps) {
                repEl.innerHTML = `<i class="fa-solid fa-repeat opacity-60"></i> ${escHtml(ovelse.reps)}`;
                repEl.style.display = 'inline-flex';
            } else {
                repEl.innerHTML = '';
                repEl.style.display = 'none';
            }
        }
        if (metaPillsEl) {
            let metaHtml = '';
            if (hasRole) {
                metaHtml += `<span class="fysio-pill fysio-pill--role">${escHtml(ovelse.role_label)}</span>`;
            }
            equipList.forEach(item => {
                metaHtml += `<span class="fysio-pill fysio-pill--equip">${escHtml(item)}</span>`;
            });
            metaPillsEl.innerHTML = metaHtml;
        }
        if (repsContainer) {
            repsContainer.style.display = (hasReps || hasRole || equipList.length > 0) ? 'flex' : 'none';
        }

        const videoContainer = document.getElementById('modal-video-container');
        const videoThumb = document.getElementById('modal-video-thumb');
        const playOverlay = document.getElementById('modal-play-overlay');
        const videoPlayer = document.getElementById('modal-video-player');
        const hintOverlay = document.getElementById('video-hint-overlay');
        const attributionLink = document.getElementById('modal-video-attribution');
        const exorliveId = String(ovelse.exorlive_id || '');
        const videoCulture = String(ovelse.video_culture || 'nb-NO');
        const hasExorLiveVideo = /^\d+$/.test(exorliveId);

        if (videoPlayer) {
            videoPlayer.innerHTML = '';
            videoPlayer.classList.add('hidden');
        }
        if (attributionLink) attributionLink.classList.add('hidden');
        if (hintOverlay) {
            hintOverlay.classList.add('hidden');
        }
        if (hintTimeoutId) clearTimeout(hintTimeoutId);

        if (videoContainer) {
            if ((ovelse.bilde_url && ovelse.bilde_url.trim() !== '') || (ovelse.video_url && ovelse.video_url.trim() !== '') || hasExorLiveVideo) {
                videoContainer.style.setProperty('display', 'flex', 'important');

                let vidUrl = ovelse.video_url || '';
                const youtubeMatch = /^https:\/\/www\.youtube\.com\/watch\?v=([A-Za-z0-9_-]{11})$/.exec(vidUrl);
                const vimeoMatch = /^https:\/\/player\.vimeo\.com\/video\/([0-9]+)(?:\?h=([A-Za-z0-9]+))?$/.exec(vidUrl);
                const isAnimatedImage = /^https:\/\/[^\s?#]+\.(?:gif|webp)(?:\?[^\s#]*)?$/i.test(vidUrl);
                let isYouTube = !!youtubeMatch;
                let isExorLive = hasExorLiveVideo;

                if (isExorLive && videoPlayer) {
                    const safeCulture = /^[a-z]{2}-[A-Z]{2}$/.test(videoCulture) ? videoCulture : 'nb-NO';
                    const exorliveUrl = `https://exorlive.com/video/?culture=${encodeURIComponent(safeCulture)}&ex=${encodeURIComponent(exorliveId)}`;
                    if (videoThumb) videoThumb.style.display = 'none';
                    if (playOverlay) playOverlay.style.setProperty('display', 'none', 'important');
                    videoPlayer.classList.remove('hidden');
                    if (attributionLink) attributionLink.classList.remove('hidden');
                    if (hintOverlay) {
                        hintOverlay.classList.remove('hidden');
                        hintOverlay.style.opacity = '1';
                        hintTimeoutId = setTimeout(() => { hintOverlay.style.opacity = '0'; }, 4000);
                    }
                    videoPlayer.innerHTML = `<iframe src="${exorliveUrl}&autoplay=false&repeat=true&hd=true" class="w-full h-full absolute top-0 left-0 border-0 scale-[1.32]" style="transform-origin: center center;" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>`;
                } else if (isAnimatedImage && videoPlayer) {
                    if (videoThumb) videoThumb.style.display = 'none';
                    if (playOverlay) playOverlay.style.setProperty('display', 'none', 'important');
                    if (hintOverlay) hintOverlay.classList.add('hidden');
                    videoPlayer.classList.remove('hidden');
                    videoPlayer.innerHTML = `<img src="${escHtml(vidUrl)}" alt="${escHtml(ovelse.navn || '')}" class="w-full h-full object-contain absolute top-0 left-0 bg-slate-50" loading="lazy" decoding="async" />`;
                } else if (isYouTube && videoPlayer) {
                    if (videoThumb) videoThumb.style.display = 'none';
                    if (playOverlay) playOverlay.style.setProperty('display', 'none', 'important');
                    videoPlayer.classList.remove('hidden');
                    if (hintOverlay) {
                        hintOverlay.classList.remove('hidden');
                        hintOverlay.style.opacity = '1';
                        hintTimeoutId = setTimeout(() => { hintOverlay.style.opacity = '0'; }, 4000);
                    }
                    const videoId = youtubeMatch[1];
                    videoPlayer.innerHTML = `<iframe src="https://www.youtube.com/embed/${videoId}?rel=0" class="w-full h-full absolute top-0 left-0 border-0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>`;
                } else if (vimeoMatch && videoPlayer) {
                    if (videoThumb) videoThumb.style.display = 'none';
                    if (playOverlay) playOverlay.style.setProperty('display', 'none', 'important');
                    videoPlayer.classList.remove('hidden');
                    const vimeoUrl = new URL(vidUrl);
                    vimeoUrl.searchParams.set('autoplay', 'false');
                    videoPlayer.innerHTML = `<iframe src="${vimeoUrl.href}" class="w-full h-full absolute top-0 left-0 border-0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>`;
                } else {
                    if (videoThumb) {
                        videoThumb.src = isSafeUrl(ovelse.bilde_url) ? ovelse.bilde_url.trim() : '';
                        videoThumb.style.display = 'block';
                    }
                    if (vidUrl.trim() !== '' && isSafeUrl(vidUrl) && playOverlay && videoPlayer) {
                        playOverlay.style.setProperty('display', 'flex', 'important');
                        playOverlay.onclick = function() {
                            playOverlay.style.setProperty('display', 'none', 'important');
                            if (videoThumb) videoThumb.style.display = 'none';
                            videoPlayer.classList.remove('hidden');
                            videoPlayer.innerHTML = `<video src="${escHtml(vidUrl)}" class="w-full h-full object-cover" controls autoplay playsinline></video>`;
                        };
                    } else if (playOverlay) {
                        playOverlay.style.setProperty('display', 'none', 'important');
                    }
                }
            } else {
                videoContainer.style.setProperty('display', 'none', 'important');
            }
        }

        updateNavButtons();
    }

    function updateNavButtons() {
        const prevBtn = document.getElementById('btn-prev');
        const nextBtn = document.getElementById('btn-next');
        const finishBtn = document.getElementById('btn-finish');

        if (prevBtn) prevBtn.disabled = activeTabIndex === 0;

        if (currentProgram && currentProgram.ovelser && activeTabIndex === currentProgram.ovelser.length - 1) {
            if (nextBtn) nextBtn.style.display = 'none';
            if (finishBtn) {
                finishBtn.style.display = 'flex';
                finishBtn.classList.remove('hidden');
            }
        } else {
            if (nextBtn) nextBtn.style.display = 'flex';
            if (finishBtn) finishBtn.style.display = 'none';
        }
    }

    window.nextExercise = function() {
        if (currentProgram && currentProgram.ovelser && activeTabIndex < currentProgram.ovelser.length - 1) {
            activeTabIndex++;
            renderTabs();
            renderActiveExercise();
        }
    };

    window.prevExercise = function() {
        if (activeTabIndex > 0) {
            activeTabIndex--;
            renderTabs();
            renderActiveExercise();
        }
    };

    function scrollToBottom() {
        requestAnimationFrame(() => {
            const scrollArea = document.getElementById('fysio-chat-scroll');
            if (!scrollArea) return;
            scrollArea.scrollTo({ top: scrollArea.scrollHeight, behavior: 'smooth' });
        });
    }

    function scrollToSmart() {
        requestAnimationFrame(() => {
            const scrollArea = document.getElementById('fysio-chat-scroll');
            if (!scrollArea) return;
            const msgCont = document.getElementById('fysio-message-container');
            if (!msgCont) return;
            const messages = msgCont.children;
            if (messages.length > 0) {
                const lastMsg = messages[messages.length - 1];
                if (lastMsg.offsetHeight > scrollArea.clientHeight * 0.6) {
                    const areaRect = scrollArea.getBoundingClientRect();
                    const lastRect = lastMsg.getBoundingClientRect();
                    const targetTop = Math.max(0, scrollArea.scrollTop + (lastRect.top - areaRect.top) - 20);
                    scrollArea.scrollTo({ top: targetTop, behavior: 'smooth' });
                } else {
                    scrollArea.scrollTo({ top: scrollArea.scrollHeight, behavior: 'smooth' });
                }
            } else {
                scrollArea.scrollTo({ top: scrollArea.scrollHeight, behavior: 'smooth' });
            }
        });
    }

    function addUserMessage(text, isUser = true) {
        const container = document.getElementById('fysio-message-container');
        if (!container) return;
        if (isUser) {
            container.insertAdjacentHTML('beforeend', `<div class="fysio-user-msg-row flex flex-col max-w-[85%] sm:max-w-[70%] message-enter print-hidden" style="align-self: flex-end !important; display: flex !important; max-width: 85% !important; margin-bottom: 0.5rem !important;"><div class="fysio-user-msg-bubble">${escHtml(text)}</div></div>`);
        } else {
            container.insertAdjacentHTML('beforeend', `<div class="fysio-bot-msg-row message-enter print-hidden"><div class="fysio-bot-msg-bubble">${escHtml(text)}</div></div>`);
        }
        scrollToSmart();
        updateNewChatBtnState();
    }

    function parseNorwegianPrice(str) {
        if (!str) return NaN;
        const normalized = String(str)
            .replace(/(\d)\.(\d{3})(?!\d)/g, '$1$2')
            .replace(/\s+/g, '')
            .replace(/[^0-9,.]/g, '')
            .replace(',', '.');
        return parseFloat(normalized);
    }

    function lagPrisInfo(prisStr, forprisStr, rawPrice, rawRegular) {
        let prisNum = (typeof rawPrice === 'number' && isFinite(rawPrice) && rawPrice > 0) ? rawPrice : parseNorwegianPrice(prisStr);
        let forprisNum = (typeof rawRegular === 'number' && isFinite(rawRegular) && rawRegular > 0) ? rawRegular : parseNorwegianPrice(forprisStr);
        let rabattPill = '';
        let forprisHtml = '';
        let sparHtml = '<span></span>';
        if (forprisNum > prisNum && prisNum > 0) {
            let rabattProsent = Math.round(((forprisNum - prisNum) / forprisNum) * 100);
            let sparBelop = Math.round(forprisNum - prisNum);
            if (rabattProsent > 0) {
                rabattPill = `<span class="fysio-fp-deal-card__badge">-${rabattProsent} %</span>`;
                forprisHtml = `<span class="fysio-fp-deal-card__old-price">${escHtml(forprisStr)}</span>`;
            }
            if (sparBelop > 0) {
                sparHtml = `<span class="fysio-fp-deal-card__save">Spar ${sparBelop.toLocaleString('nb-NO')},-</span>`;
            }
        }
        return { rabattPill, forprisHtml, sparHtml };
    }

    function safeReplace(str, find, replace) {
        let rep = (replace !== undefined && replace !== null) ? replace : '';
        return str.split(find).join(rep);
    }

    function cleanFakeUrl(url, isImage) {
        if (!url) return '';
        let val = url.toString().trim();
        if (val === '' || val === '#') return isImage ? '' : '#';
        if (val.toLowerCase().includes('bilde_url') || val === 'URL' || val.toLowerCase() === 'url') return isImage ? '' : '#';
        if (!/^https?:\/\//i.test(val)) return isImage ? '' : '#';
        if (/["'<>`\s\\]/.test(val)) return isImage ? '' : '#';
        return val;
    }

    function addBotMessage(data) {
        const messageContainer = document.getElementById('fysio-message-container');
        if (!messageContainer) return;

        const templates = {
            grid: (document.getElementById('tpl-grid') || {}).innerHTML || '',
            gridItem: (document.getElementById('tpl-grid-item') || {}).innerHTML || '',
            exorliveBtn: (document.getElementById('tpl-exorlive-btn') || {}).innerHTML || '',
            liteKort: (document.getElementById('tpl-lite-kort') || {}).innerHTML || '',
            klinikkListe: (document.getElementById('tpl-klinikk-liste') || {}).innerHTML || '',
            stortKort: (document.getElementById('tpl-stort-kort') || {}).innerHTML || '',
            triageResult: (document.getElementById('tpl-triage-result') || {}).innerHTML || '',
            artikler: (document.getElementById('tpl-artikler') || {}).innerHTML || '',
            artikkelItem: (document.getElementById('tpl-artikkel-item') || {}).innerHTML || ''
        };

        let msgHtml = data.message ? renderSafeMarkdown(data.message) : '';
        let extraHTML = '';
        let articlesHTML = '';
        let choicesHTML = '';
        const isMulti = data.multiselect === true;

        if (data.choices && Array.isArray(data.choices) && data.choices.length > 0) {
            let btnsStr = '';
            data.choices.forEach(valg => {
                const extraCls = (isMulti ? ' fysio-dyn-btn--multi' : '') + (valg === 'Prøv igjen' ? ' fysio-dyn-btn--retry' : '');
                btnsStr += `<button type="button" class="fysio-dyn-btn${extraCls}" data-text="${escHtml(valg)}">${escHtml(valg)}</button>`;
            });
            if (isMulti) {
                btnsStr += `<div class="w-full mt-2"><button type="button" class="fysio-confirm-multi-btn shadow-sm cursor-pointer transition-all w-full" style="border-radius: 9999px !important; padding: 10px 18px !important; font-size: 14px !important; font-weight: 600 !important; border: none !important; background-color: #e5e7eb !important; color: #374151 !important;">Ingen av disse</button></div>`;
            }
            choicesHTML = `<div class="fysio-choices-container message-enter print-hidden" data-multiselect="${isMulti}">${btnsStr}</div>`;
        }

        if (data.card && data.card.type && data.card.type !== 'none' && data.card.data) {
            const c = data.card.data;
            const statusStr = String(c.status || '');
            const isCompactHistory = statusStr === 'Kort vist i UI for å spare tokens.' || statusStr.indexOf('compact_') === 0;

            if (!isCompactHistory) {
                switch ((data.card.type || '').toLowerCase()) {
                    case 'exorlive':
                        let dataIndex = window.modalDataStore.push(c) - 1;
                        let tplEx = templates.exorliveBtn;
                        const exCount = Array.isArray(c.ovelser) ? c.ovelser.length : 0;
                        const exSubtitle = exCount > 0 ? ('Åpne program · ' + exCount + (exCount === 1 ? ' øvelse' : ' øvelser')) : 'Åpne program';
                        tplEx = safeReplace(tplEx, '{INDEX}', dataIndex);
                        tplEx = safeReplace(tplEx, '{SUBTITLE}', escHtml(exSubtitle));
                        tplEx = safeReplace(tplEx, '{TITTEL}', escHtml(c.tittel || 'Treningsprogram'));
                        extraHTML = tplEx;
                        break;

                    case 'grid':
                        let itemsHTML = '';
                        if (c.items) {
                            c.items.forEach(i => {
                                let prisData = lagPrisInfo(i.pris, i.forpris, i.raw_price, i.raw_regular_price);
                                let tpl = templates.gridItem;
                                tpl = safeReplace(tpl, '{TITTEL}', escHtml(i.tittel || ''));
                                tpl = safeReplace(tpl, '{BUTIKK}', escHtml(i.butikk || ''));
                                tpl = safeReplace(tpl, '{PRIS}', escHtml(i.pris || ''));
                                tpl = safeReplace(tpl, '{FORPRIS_HTML}', prisData.forprisHtml);
                                tpl = safeReplace(tpl, '{RABATT_PILL}', prisData.rabattPill);
                                tpl = safeReplace(tpl, '{SPAR_HTML}', prisData.sparHtml);
                                tpl = safeReplace(tpl, '{URL}', escHtml(cleanFakeUrl(i.url, false)));
                                tpl = safeReplace(tpl, '{BILDE_URL}', escHtml(cleanFakeUrl(i.bilde_url, true)));
                                itemsHTML += tpl;
                            });
                        }
                        extraHTML = safeReplace(safeReplace(templates.grid, '{GRID_TITTEL}', escHtml(c.tittel || 'Anbefalt utstyr')), '{GRID_ITEMS}', itemsHTML);
                        break;

                    case 'liste':
                        let listeHTML = '';
                        if (c.items) {
                            c.items.forEach(i => {
                                let fallbackSvg = 'data:image/svg+xml;base64,PHN2ZyB2aWV3Qm94PSIwIDAgMzAwIDMwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KICA8ZGVmcz4KICAgIDxsaW5lYXJHcmFkaWVudCBpZD0iYmciIHgxPSIwIiB5MT0iMCIgeDI9IjAiIHkyPSIxIj4KICAgICAgPHN0b3Agb2Zmc2V0PSIwJSIgc3RvcC1jb2xvcj0iI2Q0ZWFkZiIvPgogICAgICA8c3RvcCBvZmZzZXQ9IjEwMCUiIHN0b3AtY29sb3I9IiNiOGQ5YzgiLz4KICAgIDwvbGluZWFyR3JhZGllbnQ+CiAgPC9kZWZzPgogIDxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMzAwIiBmaWxsPSJ1cmwoI2JnKSIvPgogIDxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMTYwIiBmaWxsPSIjYzhlNGQ4Ii8+CiAgPCEtLSBidWlsZGluZyAtLT4KICA8cmVjdCB4PSI1NSIgeT0iMTIwIiB3aWR0aD0iMTkwIiBoZWlnaHQ9IjE1MCIgcng9IjYiIGZpbGw9IiNlOGY0ZWQiLz4KICA8cmVjdCB4PSI1NSIgeT0iMTIwIiB3aWR0aD0iMTkwIiBoZWlnaHQ9IjMwIiBmaWxsPSIjYjBkMGJlIi8+CiAgPCEtLSB3aW5kb3dzIHJvdyAxIC0tPgogIDxyZWN0IHg9Ijc1IiB5PSIxNjIiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjg1Ii8+CiAgPHJlY3QgeD0iMTMwIiB5PSIxNjIiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjg1Ii8+CiAgPHJlY3QgeD0iMTg1IiB5PSIxNjIiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjg1Ii8+CiAgPCEtLSB3aW5kb3dzIHJvdyAyIC0tPgogIDxyZWN0IHg9Ijc1IiB5PSIyMDgiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjciLz4KICA8cmVjdCB4PSIxODUiIHk9IjIwOCIgd2lkdGg9IjQwIiBoZWlnaHQ9IjM0IiByeD0iNSIgZmlsbD0id2hpdGUiIG9wYWNpdHk9IjAuNyIvPgogIDwhLS0gZG9vciAtLT4KICA8cmVjdCB4PSIxMTgiIHk9IjIxMCIgd2lkdGg9IjY0IiBoZWlnaHQ9IjYwIiByeD0iNSIgZmlsbD0id2hpdGUiIG9wYWNpdHk9IjAuNzUiLz4KICA8IS0tIG1lZGljYWwgY3Jvc3MgY2lyY2xlIC0tPgogIDxjaXJjbGUgY3g9IjE1MCIgY3k9IjEwOCIgcj0iNDQiIGZpbGw9IiMwMEE4NzgiLz4KICA8cmVjdCB4PSIxMzgiIHk9Ijg4IiB3aWR0aD0iMjQiIGhlaWdodD0iNDAiIHJ4PSI1IiBmaWxsPSJ3aGl0ZSIvPgogIDxyZWN0IHg9IjEyOCIgeT0iOTgiIHdpZHRoPSI0NCIgaGVpZ2h0PSIyMCIgcng9IjUiIGZpbGw9IndoaXRlIi8+CiAgPCEtLSBncm91bmQgLS0+CiAgPHJlY3QgeD0iMCIgeT0iMjcwIiB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwIiBmaWxsPSIjOWRjOGIwIi8+Cjwvc3ZnPg==';
                                let rawImg = cleanFakeUrl(i.bilde_url, true);
                                let bildeUrl = rawImg !== '' ? rawImg : fallbackSvg;
                                const telRaw = String(i.telefon || '').trim();
                                const telDigits = /^[+0-9 ().-]+$/.test(telRaw) ? telRaw.replace(/[^\d+]/g, '') : '';
                                let phoneBtn = telDigits ? `<a href="tel:${escHtml(telDigits)}" class="fysio-clinic-btn fysio-clinic-btn--phone" title="Ring"><i class="fa-solid fa-phone" aria-hidden="true"></i></a>` : '';

                                let tpl = templates.klinikkListe;
                                tpl = safeReplace(tpl, '{TITTEL}', escHtml(i.tittel || 'Klinikk'));
                                tpl = safeReplace(tpl, '{RATING}', escHtml(String(i.rating || 'Ny')));
                                tpl = safeReplace(tpl, '{ADRESSE}', escHtml(i.adresse || 'Adresse ikke oppgitt'));
                                tpl = safeReplace(tpl, '{PHONE_BTN}', phoneBtn);
                                tpl = safeReplace(tpl, '{URL}', escHtml(cleanFakeUrl(i.url, false)));
                                tpl = safeReplace(tpl, '{BILDE_URL}', escHtml(bildeUrl));
                                listeHTML += tpl;
                            });
                        }
                        extraHTML = `<div class="flex flex-col w-full mt-1"><h3 style="font-size: 14px !important; font-weight: 700 !important; color: #6b7280 !important; margin: 0 0 8px 0 !important; text-transform: uppercase !important; letter-spacing: 0.05em !important; display: flex !important; align-items: center !important; gap: 8px !important;"><i class="fa-solid fa-map-location-dot" style="color: #00A878 !important;"></i> ${escHtml(c.tittel || 'Klinikker i nærheten')}</h3>${listeHTML}<div class="mt-1 px-2 sm:w-[480px]"><span style="font-size: 11px !important; color: #9ca3af !important; display: flex !important; align-items: center !important; gap: 6px !important; margin: 0 !important;"><i class="fa-brands fa-google" style="color: #d1d5db !important;"></i> Resultater fra Google Places</span></div></div>`;
                        break;

                    case 'lite_kort':
                        let prisDataLite = lagPrisInfo(c.pris, c.forpris, c.raw_price, c.raw_regular_price);
                        let tplLite = templates.liteKort;
                        tplLite = safeReplace(tplLite, '{TITTEL}', escHtml(c.tittel || ''));
                        tplLite = safeReplace(tplLite, '{BUTIKK}', escHtml(c.butikk || ''));
                        tplLite = safeReplace(tplLite, '{BESKRIVELSE}', escHtml(c.beskrivelse || ''));
                        tplLite = safeReplace(tplLite, '{PRIS}', escHtml(c.pris || ''));
                        tplLite = safeReplace(tplLite, '{FORPRIS_HTML}', prisDataLite.forprisHtml);
                        tplLite = safeReplace(tplLite, '{RABATT_PILL_LITE}', prisDataLite.rabattPill);
                        tplLite = safeReplace(tplLite, '{SPAR_HTML}', prisDataLite.sparHtml);
                        tplLite = safeReplace(tplLite, '{URL}', escHtml(cleanFakeUrl(c.url, false)));
                        tplLite = safeReplace(tplLite, '{BILDE_URL}', escHtml(cleanFakeUrl(c.bilde_url, true)));
                        extraHTML = tplLite;
                        break;

                    case 'stort_kort':
                        let prisDataStort = lagPrisInfo(c.pris, c.forpris, c.raw_price, c.raw_regular_price);
                        let tplStort = templates.stortKort;
                        tplStort = safeReplace(tplStort, '{TITTEL}', escHtml(c.tittel || ''));
                        tplStort = safeReplace(tplStort, '{BUTIKK}', escHtml(c.butikk || ''));
                        tplStort = safeReplace(tplStort, '{BESKRIVELSE}', escHtml(c.beskrivelse || ''));
                        tplStort = safeReplace(tplStort, '{PRIS}', escHtml(c.pris || ''));
                        tplStort = safeReplace(tplStort, '{FORPRIS_HTML}', prisDataStort.forprisHtml);
                        tplStort = safeReplace(tplStort, '{RABATT_PILL}', prisDataStort.rabattPill);
                        tplStort = safeReplace(tplStort, '{SPAR_HTML}', prisDataStort.sparHtml);
                        tplStort = safeReplace(tplStort, '{URL}', escHtml(cleanFakeUrl(c.url, false)));
                        tplStort = safeReplace(tplStort, '{BILDE_URL}', escHtml(cleanFakeUrl(c.bilde_url, true)));
                        extraHTML = tplStort;
                        break;

                    case 'triage_resultat':
                        cardIdCounter++;
                        let sevBg = 'green-50', sevText = 'green-600', sevDot = 'green-600';
                        if (c.alvorlighetsgrad === 'Høy' || c.alvorlighetsgrad === 'Kritisk') { sevBg = 'red-50'; sevText = 'red-600'; sevDot = 'red-600'; }
                        else if (c.alvorlighetsgrad === 'Moderat') { sevBg = 'orange-50'; sevText = 'orange-600'; sevDot = 'orange-600'; }

                        let diffHtml = c.differensial ? `<div class="mt-4 pt-4 border-t border-gray-100 text-[13px]"><span style="font-weight: 700 !important; color: #1A2A3A !important;">Kan forveksles med:</span> <span style="color: #4b5563 !important;">${escHtml(c.differensial)}</span></div>` : '';

                        let anamneseRows = '';
                        if (typeof c.notat_anamnese === 'string') {
                            anamneseRows = `<div class="flex flex-col sm:grid sm:grid-cols-2 gap-1 sm:gap-4 p-3 sm:p-4 print-force-bg"><div style="color: #6b7280 !important; font-weight: 500 !important;">Sammendrag</div><div style="font-weight: 700 !important; color: #1A2A3A !important;">${escHtml(c.notat_anamnese)}</div></div>`;
                        } else if (c.notat_anamnese && Array.isArray(c.notat_anamnese)) {
                            c.notat_anamnese.forEach((row, idx) => {
                                let border = idx !== c.notat_anamnese.length - 1 ? 'border-b border-gray-100' : '';
                                anamneseRows += `<div class="flex flex-col sm:grid sm:grid-cols-2 gap-1 sm:gap-4 p-3 sm:p-4 ${border} print-force-bg"><div style="color: #6b7280 !important; font-weight: 500 !important;">${escHtml(row.sporsmal)}</div><div style="font-weight: 700 !important; color: #1A2A3A !important;">${escHtml(row.svar)}</div></div>`;
                            });
                        }

                        const rawFlags = (c.notat_rode_flagg || '').trim();
                        const isSafe = rawFlags === '' || /^(ingen|nei|ikke|ikke noe|none|no\b)/i.test(rawFlags);
                        let flagBg = isSafe ? 'green-50' : 'red-50', flagBorder = isSafe ? 'green-200' : 'red-200', flagText = isSafe ? 'green-700' : 'red-700', flagIcon = isSafe ? 'fa-check text-[#00A878]' : 'fa-triangle-exclamation text-red-600';

                        let dateStr = new Date().toLocaleDateString('no-NB');
                        let noteId = 'FN-' + Math.floor(10000 + Math.random() * 90000);

                        let tplTriage = templates.triageResult;
                        tplTriage = safeReplace(tplTriage, '{ID}', cardIdCounter);
                        tplTriage = safeReplace(tplTriage, '{TITTEL}', escHtml(c.tittel || 'Oppsummering'));
                        tplTriage = safeReplace(tplTriage, '{KATEGORI}', escHtml(c.kategori || 'Generell'));
                        tplTriage = safeReplace(tplTriage, '{ALVORLIGHET}', escHtml(c.alvorlighetsgrad || 'Lav'));
                        tplTriage = safeReplace(tplTriage, '{SEV_BG}', sevBg);
                        tplTriage = safeReplace(tplTriage, '{SEV_TEXT}', sevText);
                        tplTriage = safeReplace(tplTriage, '{SEV_DOT}', sevDot);
                        tplTriage = safeReplace(tplTriage, '{FORKLARING}', renderSafeMarkdown(c.forklaring || ''));
                        tplTriage = safeReplace(tplTriage, '{DIFFERENSIAL_HTML}', diffHtml);
                        tplTriage = safeReplace(tplTriage, '{TILTAK_NA}', renderSafeMarkdown(c.tiltak_na || '', { dark: true }));
                        tplTriage = safeReplace(tplTriage, '{TILTAK_VIDERE}', renderSafeMarkdown(c.tiltak_videre || '', { dark: true }));
                        tplTriage = safeReplace(tplTriage, '{ANAMNESE_ROWS}', anamneseRows);
                        tplTriage = safeReplace(tplTriage, '{FLAG_BG}', flagBg);
                        tplTriage = safeReplace(tplTriage, '{FLAG_BORDER}', flagBorder);
                        tplTriage = safeReplace(tplTriage, '{FLAG_TEXT}', flagText);
                        tplTriage = safeReplace(tplTriage, '{FLAG_ICON}', flagIcon);
                        tplTriage = safeReplace(tplTriage, '{RODE_FLAGG}', renderSafeMarkdown(c.notat_rode_flagg || 'Ingen varselsymptomer avdekket.'));
                        tplTriage = safeReplace(tplTriage, '{HYPOTESE}', renderSafeMarkdown(c.notat_hypotese || 'Uspesifisert plage.'));
                        tplTriage = safeReplace(tplTriage, '{ICPC2}', escHtml(c.notat_icpc2 || 'Uspesifisert'));
                        tplTriage = safeReplace(tplTriage, '{ICD10}', escHtml(c.notat_icd10 || 'Uspesifisert'));
                        tplTriage = safeReplace(tplTriage, '{NOTE_ID}', noteId);
                        tplTriage = safeReplace(tplTriage, '{DATO}', dateStr);
                        extraHTML = tplTriage;
                        break;
                }
            }
        }

        if (Array.isArray(data.articles) && data.articles.length > 0 && templates.artikler && templates.artikkelItem) {
            let artItemsHTML = '';
            data.articles.forEach(art => {
                if (!art || !isSafeUrl(art.url)) return;
                let tplArt = templates.artikkelItem;
                tplArt = safeReplace(tplArt, '{URL}', escHtml(art.url.trim()));
                tplArt = safeReplace(tplArt, '{TITTEL}', escHtml(art.tittel || 'Artikkel'));
                tplArt = safeReplace(tplArt, '{UTDRAG}', escHtml(art.utdrag || ''));
                artItemsHTML += tplArt;
            });
            if (artItemsHTML) {
                articlesHTML = safeReplace(templates.artikler, '{ARTIKKEL_ITEMS}', artItemsHTML);
            }
        }

        if (msgHtml) {
            const isError = Boolean(data.is_error);
            const copyText = isError ? '' : formatPlainCopyText(data.message || '');
            const hasCard = Boolean(extraHTML || articlesHTML);
            const isShortQuestion = !hasCard && copyText.length < 180 && /\?\s*$/.test(copyText);
            let copyAction = '';
            if (copyText && !isShortQuestion) {
                const copyIdx = copyStore.push(copyText) - 1;
                copyAction = `<div class="fysio-msg-actions print-hidden"><button type="button" class="fysio-copy-btn" data-copy-index="${copyIdx}" aria-label="Kopier svar"><i class="fa-regular fa-copy" aria-hidden="true"></i><span>Kopier</span></button></div>`;
            }
            const errCls = isError ? ' fysio-error-row' : '';
            const html = `<div class="fysio-bot-msg-row${errCls} message-enter print-hidden"><div class="fysio-bot-msg-bubble">${msgHtml}</div>${copyAction}</div>`;
            messageContainer.insertAdjacentHTML('beforeend', html);
        }
        if (extraHTML || articlesHTML || choicesHTML) {
            messageContainer.insertAdjacentHTML('beforeend', extraHTML + articlesHTML + choicesHTML);
        }
        scrollToSmart();
        updateNewChatBtnState();
    }

    function setInputLocked(locked) {
        isSending = locked;
        const input = document.getElementById('fysio-input');
        const sendBtn = document.getElementById('fysio-send-btn');
        const micBtn = document.getElementById('fysio-mic-btn');
        if (!input || !sendBtn) return;
        input.disabled = locked;
        sendBtn.setAttribute('aria-disabled', locked ? 'true' : 'false');
        if (micBtn) micBtn.disabled = locked;
        if (locked) {
            sendBtn.classList.add('fysio-send-disabled');
            sendBtn.classList.remove('fysio-send-active');
        } else {
            if (input.value.trim().length > 0) {
                sendBtn.classList.remove('fysio-send-disabled');
                sendBtn.classList.add('fysio-send-active');
            }
        }
    }

    function startTypingStatus(text) {
        const typing = document.getElementById('fysio-typing');
        const label = document.getElementById('fysio-typing-label');
        clearTypingStatus();
        if (!typing) return;

        const lower = String(text || '').toLowerCase();
        let step2 = 'Henter relevante råd og data...';
        if (/pubmed|forskning|studie|evidens|kilde/.test(lower)) {
            step2 = 'Søker i fagkilder og forskning...';
        } else if (/fysioterapeut|klinikk|behandler/.test(lower)) {
            step2 = 'Søker etter lokale klinikker...';
        } else if (/øvels|program|trening|rehab/.test(lower)) {
            step2 = 'Velger tilpassede øvelser...';
        } else if (/utstyr|kjøpe|tredemølle|romaskin|sykkel|strikk|matte|støtte|pris/.test(lower)) {
            step2 = 'Sammenligner relevant utstyr...';
        }

        if (label) label.textContent = 'Analyserer meldingen din...';
        typing.classList.remove('hidden');
        typing.style.setProperty('display', 'flex', 'important');
        scrollToSmart();

        typingTimers.push(setTimeout(function() {
            if (label) label.textContent = step2;
        }, 1400));
        typingTimers.push(setTimeout(function() {
            if (label) label.textContent = 'Ferdigstiller anbefaling...';
        }, 4200));
    }

    function clearTypingStatus() {
        typingTimers.forEach(function(id) { clearTimeout(id); });
        typingTimers = [];
        const typing = document.getElementById('fysio-typing');
        const label = document.getElementById('fysio-typing-label');
        if (label) label.textContent = '';
        if (typing) {
            typing.classList.add('hidden');
            typing.style.setProperty('display', 'none', 'important');
        }
    }

    function buildCompactHistoryData(botData) {
        const clone = JSON.parse(JSON.stringify(botData));
        if (!clone.card || !clone.card.data) {
            return clone;
        }
        const type = String(clone.card.type || '').toLowerCase();
        const d = clone.card.data;

        if (type === 'triage_resultat') {
            clone.card.data = {
                status: 'compact_triage',
                tittel: d.tittel || '',
                kategori: d.kategori || '',
                alvorlighetsgrad: d.alvorlighetsgrad || '',
                notat_rode_flagg: d.notat_rode_flagg || '',
                notat_icpc2: d.notat_icpc2 || '',
                notat_icd10: d.notat_icd10 || ''
            };
        } else if (type === 'grid' || type === 'lite_kort' || type === 'stort_kort') {
            const urls = [];
            const ids = [];
            if (Array.isArray(d.items)) {
                d.items.forEach(function(item) {
                    if (item && item.url && item.url !== '#') urls.push(item.url);
                    if (item && item.id) ids.push(item.id);
                });
            }
            if (d.url && d.url !== '#') urls.push(d.url);
            if (d.id) ids.push(d.id);
            clone.card.data = {
                status: 'compact_products',
                shown_urls: urls,
                shown_ids: ids
            };
        } else if (type === 'liste') {
            clone.card.data = {
                status: 'compact_clinics',
                tittel: d.tittel || '',
                antall: Array.isArray(d.items) ? d.items.length : 0,
                info: 'Ekte verifiserte Google Places-klinikker ble vist til brukeren i UI (forkortet i historikk for å spare tokens).'
            };
        } else if (type === 'exorlive') {
            clone.card.data = {
                status: 'compact_program',
                tittel: d.tittel || '',
                antall_ovelser: Array.isArray(d.ovelser) ? d.ovelser.length : 0,
                info: 'Øvelsesprogramkort ble vist til brukeren i UI (forkortet i historikk for å spare tokens).'
            };
        } else {
            clone.card.data = { status: 'compact_card' };
        }
        return clone;
    }

    function handleSend() {
        if (isSending) return;
        const input = document.getElementById('fysio-input');
        if (!input) return;
        const text = input.value.trim();
        if (text) {
            input.value = '';
            input.style.height = '48px';

            const defGreeting = document.getElementById('default-greeting');
            if (defGreeting) defGreeting.style.setProperty('display', 'none', 'important');

            const qr = document.getElementById('quick-replies');
            if (qr) qr.style.setProperty('display', 'none', 'important');

            input.blur();
            processSend(text);
        }
    }

    async function processSend(text, opts) {
        if (isSending) return;
        opts = opts || {};
        const msgContainerEl = document.getElementById('fysio-message-container');
        if (msgContainerEl) {
            msgContainerEl.querySelectorAll('.fysio-choices-container').forEach(function(el) { el.remove(); });
        }
        lastUserMessage = text;
        setInputLocked(true);
        if (!opts.skipUserBubble) {
            messageCount++;
            addUserMessage(text);
        }
        startTypingStatus(text);

        const historyToSend = chatHistory.slice(-10);
        const payload = {
            message: text,
            msg_count: messageCount,
            history_b64: btoa(encodeURIComponent(JSON.stringify(historyToSend)))
        };

        chatHistory.push({ role: 'user', parts: [{ text: text }] });

        try {
            let response;
            const maxAttempts = 2;
            for (let attempt = 1; attempt <= maxAttempts; attempt++) {
                const controller = new AbortController();
                const timeoutId = setTimeout(function() { controller.abort(); }, 35000);
                try {
                    response = await fetch(restUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(payload),
                        signal: controller.signal
                    });
                    clearTimeout(timeoutId);
                    break;
                } catch (fetchErr) {
                    clearTimeout(timeoutId);
                    const isNetworkDrop = fetchErr && fetchErr.name === 'TypeError';
                    if (isNetworkDrop && attempt < maxAttempts) {
                        await new Promise(function(resolve) { setTimeout(resolve, 450); });
                        continue;
                    }
                    throw fetchErr;
                }
            }

            let botData = {};
            const rawText = await response.text();
            try {
                botData = JSON.parse(rawText);
            } catch(parseErr) {
                throw new Error("Serveren svarte med ugyldig data. Prøv igjen.");
            }

            if (!response.ok) {
                throw new Error(botData.message || ("Serverfeil: " + response.status));
            }

            clearTypingStatus();

            if (botData.is_error) {
                chatHistory.pop();
                addBotMessage(botData);
            } else if (botData.message || botData.card) {
                addBotMessage(botData);
                const historyBotData = buildCompactHistoryData(botData);
                chatHistory.push({ role: 'model', parts: [{ text: JSON.stringify(historyBotData) }] });
                saveSession();
            }
        } catch (error) {
            chatHistory.pop();
            clearTypingStatus();
            console.error("Fysio Chat Error:", error);
            const rawMsg = error && error.message ? String(error.message) : '';
            let msg;
            if (error && error.name === 'AbortError') {
                msg = 'Tilkoblingen tok for lang tid. Vennligst prøv igjen.';
            } else if ((error && error.name === 'TypeError') || /failed to fetch|load failed|networkerror/i.test(rawMsg)) {
                msg = 'Kunne ikke koble til serveren akkurat nå. Vennligst prøv igjen.';
            } else {
                msg = rawMsg || 'Noe gikk galt. Vennligst prøv igjen.';
            }
            addUserMessage("⚠️ " + msg, false);
        } finally {
            setInputLocked(false);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const input = document.getElementById('fysio-input');
        const sendBtn = document.getElementById('fysio-send-btn');
        const micBtn = document.getElementById('fysio-mic-btn');
        const msgContainer = document.getElementById('fysio-message-container');
        const defGreeting = document.getElementById('default-greeting');
        const qrContainer = document.getElementById('quick-replies');
        const fysioForm = document.getElementById('fysio-form');

        if (!input || !msgContainer) return;

        const appContainer = document.querySelector('.fysio-app-container');
        const printContainer = document.getElementById('print-container');
        const backLink = document.getElementById('fysio-back-link');
        const newChatBtn = document.getElementById('fysio-new-chat-btn');
        const scrollBottomBtn = document.getElementById('fysio-scroll-bottom-btn');
        const scrollAreaEl = document.getElementById('fysio-chat-scroll');

        if (backLink) {
            backLink.addEventListener('click', (e) => {
                if (backLink.dataset.explicitBack === 'true') {
                    return;
                }
                if (document.referrer && window.history.length > 1) {
                    try {
                        const refUrl = new URL(document.referrer);
                        if (refUrl.origin === window.location.origin && refUrl.href !== window.location.href) {
                            e.preventDefault();
                            window.history.back();
                        }
                    } catch (err) {}
                }
            });
        }

        if (newChatBtn) {
            newChatBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                const hasMessages = Boolean((msgContainer && msgContainer.children.length > 0) || chatHistory.length > 0);
                if (!hasMessages) return;

                if (newChatBtn.dataset.confirmPending === 'true') {
                    cancelResetConfirm();
                    window.fysioSoftReset();
                    return;
                }

                newChatBtn.dataset.confirmPending = 'true';
                newChatBtn.classList.add('is-confirming');
                const label = newChatBtn.querySelector('.fysio-header-btn__label');
                if (label) label.textContent = 'Nullstill?';

                if (resetConfirmTimer) clearTimeout(resetConfirmTimer);
                resetConfirmTimer = setTimeout(cancelResetConfirm, 3500);
            });

            document.addEventListener('click', (e) => {
                if (newChatBtn.dataset.confirmPending === 'true' && !newChatBtn.contains(e.target)) {
                    cancelResetConfirm();
                }
            });
        }

        if (scrollBottomBtn) {
            scrollBottomBtn.addEventListener('click', () => {
                scrollToBottom();
            });
        }

        if (scrollAreaEl) {
            scrollAreaEl.addEventListener('scroll', syncScrollChrome, { passive: true });
            syncScrollChrome();
        }

        function syncViewport() {
            if (!appContainer || appContainer.dataset.fullscreen !== 'true') return;

            let adminBarBottom = 0;
            const adminBar = document.getElementById('wpadminbar');
            if (adminBar) {
                const barRect = adminBar.getBoundingClientRect();
                if (barRect.height > 0) {
                    adminBarBottom = Math.max(0, Math.round(barRect.bottom));
                }
            }

            const vv = window.visualViewport;
            if (vv) {
                const vpTop = Math.max(Math.round(vv.offsetTop), adminBarBottom);
                const coveredTop = Math.max(0, adminBarBottom - vv.offsetTop);
                const vpHeight = Math.max(260, Math.round(vv.height - coveredTop));
                appContainer.style.setProperty('--fysio-vp-top', vpTop + 'px');
                appContainer.style.setProperty('--fysio-vp-height', vpHeight + 'px');

                const kbOpen = (window.innerHeight - vv.height) > 120;
                appContainer.classList.toggle('is-keyboard-open', kbOpen);
                if (kbOpen && window.scrollY !== 0) {
                    window.scrollTo(0, 0);
                }
            } else {
                appContainer.style.setProperty('--fysio-vp-top', adminBarBottom + 'px');
                appContainer.style.setProperty('--fysio-vp-height', Math.max(260, window.innerHeight - adminBarBottom) + 'px');
                appContainer.classList.remove('is-keyboard-open');
            }
        }

        if (appContainer && appContainer.dataset.fullscreen === 'true') {
            document.documentElement.classList.add('fysio-chat-fullscreen-active');
            document.body.classList.add('fysio-chat-fullscreen-active');

            if (!document.body.classList.contains('wp-admin')) {
                if (printContainer && printContainer.parentElement !== document.body) {
                    document.body.appendChild(printContainer);
                }
                if (appContainer.parentElement !== document.body) {
                    document.body.appendChild(appContainer);
                }
            }

            syncViewport();
            window.addEventListener('resize', syncViewport);
            window.addEventListener('orientationchange', () => {
                setTimeout(syncViewport, 120);
            });
            if (window.visualViewport) {
                window.visualViewport.addEventListener('resize', syncViewport);
                window.visualViewport.addEventListener('scroll', syncViewport);
            }
        }

        // Web Speech API (Speech-to-Text for Digital Fysio input bar)
        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        let recognition = null;
        let isListening = false;

        function flashPlaceholder(msg) {
            if (!input.getAttribute('data-orig-placeholder')) {
                input.setAttribute('data-orig-placeholder', input.placeholder || '');
            }
            const orig = input.getAttribute('data-orig-placeholder');
            input.placeholder = msg;
            setTimeout(function() {
                input.placeholder = orig;
            }, 3500);
        }

        if (micBtn && !SpeechRec) {
            micBtn.style.display = 'none';
            micBtn.setAttribute('aria-hidden', 'true');
        }

        function stopListening() {
            isListening = false;
            if (!micBtn) return;
            micBtn.classList.remove('is-listening');
            micBtn.setAttribute('aria-pressed', 'false');
            micBtn.setAttribute('aria-label', 'Snakk inn melding');
            const orig = input.getAttribute('data-orig-placeholder');
            if (orig) {
                input.placeholder = orig;
            }
        }

        if (SpeechRec && micBtn) {
            try {
                recognition = new SpeechRec();
                recognition.lang = 'nb-NO';
                recognition.interimResults = false;
                recognition.maxAlternatives = 1;

                recognition.onstart = function() {
                    isListening = true;
                    micBtn.classList.add('is-listening');
                    micBtn.setAttribute('aria-pressed', 'true');
                    micBtn.setAttribute('aria-label', 'Lytter... Klikk for å stoppe');
                    if (!input.getAttribute('data-orig-placeholder')) {
                        input.setAttribute('data-orig-placeholder', input.placeholder || '');
                    }
                    input.placeholder = 'Lytter... Snakk nå';
                };

                recognition.onresult = function(event) {
                    let transcript = '';
                    if (event.results && event.results.length > 0 && event.results[0][0]) {
                        transcript = event.results[0][0].transcript || '';
                    }
                    if (transcript) {
                        const existing = input.value.trim();
                        input.value = existing ? (existing + ' ' + transcript) : transcript;
                        input.dispatchEvent(new Event('input', { bubbles: true }));
                        if (typeof input.focus === 'function') {
                            input.focus();
                        }
                    }
                };

                recognition.onerror = function(event) {
                    stopListening();
                    const err = (event && event.error) || '';
                    const micErrors = {
                        'not-allowed': 'Mikrofontilgang ble avvist',
                        'service-not-allowed': 'Talesøk er blokkert av nettleseren',
                        'no-speech': 'Hørte ingenting – prøv igjen',
                        'audio-capture': 'Fant ingen mikrofon',
                        'network': 'Nettverksfeil under talesøk',
                        'language-not-supported': 'Språk støttes ikke av talesøk'
                    };
                    if (micErrors[err]) {
                        flashPlaceholder(micErrors[err]);
                    }
                };

                recognition.onend = function() {
                    stopListening();
                };
            } catch (err) {
                recognition = null;
            }
        }

        if (micBtn) {
            micBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (!recognition) {
                    flashPlaceholder('Talesøk krever Chrome, Edge eller Safari');
                    return;
                }
                if (isListening) {
                    try { recognition.stop(); } catch (err) {}
                } else {
                    try {
                        recognition.start();
                    } catch (err) {
                        stopListening();
                    }
                }
            });
        }

        if (loadSession() && chatHistory.length > 0) {
            if (defGreeting) defGreeting.style.setProperty('display', 'none', 'important');
            if (qrContainer) qrContainer.style.setProperty('display', 'none', 'important');
            chatHistory.forEach(msg => {
                if (msg.role === 'user') {
                    addUserMessage(msg.parts[0].text);
                } else {
                    try {
                        const parsed = JSON.parse(msg.parts[0].text);
                        if (parsed.card && parsed.card.data && (parsed.card.data.status === "Kort vist i UI for å spare tokens." || String(parsed.card.data.status || '').indexOf('compact_') === 0)) {
                            parsed.card.type = 'none';
                        }
                        addBotMessage(parsed);
                    } catch(e) {
                        addUserMessage(msg.parts[0].text, false);
                    }
                }
            });
            setTimeout(scrollToSmart, 200);
        }
        updateNewChatBtnState();

        input.addEventListener('input', function() {
            this.style.height = '44px';
            this.style.height = Math.min(this.scrollHeight, 120) + 'px';
            if (this.value.trim().length > 0 && !isSending) {
                sendBtn.classList.remove('fysio-send-disabled');
                sendBtn.classList.add('fysio-send-active');
                sendBtn.setAttribute('aria-disabled', 'false');
            } else {
                sendBtn.classList.add('fysio-send-disabled');
                sendBtn.classList.remove('fysio-send-active');
                sendBtn.setAttribute('aria-disabled', 'true');
            }
        });

        input.addEventListener('focus', () => {
            setTimeout(() => {
                syncViewport();
                const scrollArea = document.getElementById('fysio-chat-scroll');
                if (scrollArea) {
                    const distFromBottom = scrollArea.scrollHeight - scrollArea.scrollTop - scrollArea.clientHeight;
                    if (distFromBottom < 260) {
                        scrollToBottom();
                    }
                }
            }, 280);
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                handleSend();
            }
        });

        if (fysioForm) {
            fysioForm.addEventListener('submit', (e) => {
                e.preventDefault();
                handleSend();
            });
        }

        msgContainer.addEventListener('click', (e) => {
            const copyBtn = e.target.closest('.fysio-copy-btn');
            if (copyBtn) {
                const idx = parseInt(copyBtn.dataset.copyIndex, 10);
                if (!Number.isNaN(idx) && copyStore[idx]) {
                    copyToClipboard(copyStore[idx], copyBtn);
                }
                return;
            }

            const modalBtn = e.target.closest('.fysio-open-modal');
            if (modalBtn) {
                const idx = parseInt(modalBtn.dataset.modalIndex, 10);
                window.openSmartModal(window.modalDataStore[idx]);
                return;
            }

            if (isSending) return;

            const btn = e.target.closest('.fysio-dyn-btn');
            if (btn) {
                const container = btn.closest('.fysio-choices-container');
                if (container.dataset.multiselect === 'true') {
                    btn.classList.toggle('selected');
                    const confirmBtn = container.querySelector('.fysio-confirm-multi-btn');
                    if (confirmBtn) {
                        const selectedCount = container.querySelectorAll('.fysio-dyn-btn.selected').length;
                        if (selectedCount > 0) {
                            confirmBtn.innerHTML = 'Bekreft valg';
                            confirmBtn.style.setProperty('background-color', '#0C2340', 'important');
                            confirmBtn.style.setProperty('color', 'white', 'important');
                        } else {
                            confirmBtn.innerHTML = 'Ingen av disse';
                            confirmBtn.style.setProperty('background-color', '#e5e7eb', 'important');
                            confirmBtn.style.setProperty('color', '#374151', 'important');
                        }
                    }
                } else {
                    const val = btn.dataset.text;
                    if (val === 'Prøv igjen' && lastUserMessage) {
                        const prevEl = container.previousElementSibling;
                        if (prevEl && prevEl.classList && prevEl.classList.contains('fysio-error-row')) {
                            prevEl.remove();
                        }
                        container.remove();
                        processSend(lastUserMessage, { skipUserBubble: true });
                        return;
                    }
                    container.querySelectorAll('button').forEach(b => { b.disabled = true; });
                    btn.classList.add('is-picked', 'fysio-pop-anim');
                    btn.innerHTML = `<i class="fa-solid fa-check" style="margin-right: 6px;"></i> ${escHtml(val)}`;
                    setTimeout(() => {
                        container.remove();
                        processSend(val);
                    }, 80);
                }
            }

            const multiBtn = e.target.closest('.fysio-confirm-multi-btn');
            if (multiBtn) {
                const container = multiBtn.closest('.fysio-choices-container');
                const selected = Array.from(container.querySelectorAll('.fysio-dyn-btn.selected')).map(b => b.dataset.text);
                container.querySelectorAll('button').forEach(b => { b.disabled = true; });
                multiBtn.classList.add('fysio-pop-anim');
                multiBtn.style.setProperty('background-color', '#00A878', 'important');
                multiBtn.style.setProperty('color', 'white', 'important');
                if (selected.length > 0) {
                    multiBtn.innerHTML = '<i class="fa-solid fa-check" style="margin-right: 6px;"></i> Valg bekreftet';
                } else {
                    multiBtn.innerHTML = '<i class="fa-solid fa-check" style="margin-right: 6px;"></i> Ingen valgt';
                }
                setTimeout(() => {
                    container.remove();
                    if (selected.length > 0) {
                        processSend(selected.join(', '));
                    } else {
                        processSend('Ingen av disse');
                    }
                }, 80);
            }
        });

        if (qrContainer) {
            qrContainer.addEventListener('click', (e) => {
                if (isSending) return;
                const qBtn = e.target.closest('button');
                if (qBtn) {
                    const promptText = (qBtn.dataset.prompt || qBtn.innerText || '').trim();
                    if (!promptText) return;
                    if (defGreeting) defGreeting.style.setProperty('display', 'none', 'important');
                    qrContainer.style.setProperty('display', 'none', 'important');
                    processSend(promptText);
                }
            });
        }
        const modalOverlay = document.getElementById('fysio-modal-overlay');
        if (modalOverlay) {
            modalOverlay.addEventListener('click', (e) => {
                if (e.target === modalOverlay) {
                    window.closeModal();
                }
            });
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modalOverlay && !modalOverlay.classList.contains('hidden')) {
                window.closeModal();
            }
        });
    });
})();
