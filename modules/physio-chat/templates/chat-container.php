<?php
/**
 * Template: Interactive Physio Advisor Chat Interface.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
?>
<?php
$gear_engine_fullscreen_raw = $atts['fullscreen'] ?? 'true';
$gear_engine_is_fullscreen  = filter_var( $gear_engine_fullscreen_raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
if ( null === $gear_engine_is_fullscreen ) {
	$gear_engine_is_fullscreen = true;
}

$gear_engine_chat_height = isset( $atts['height'] ) && is_string( $atts['height'] ) ? trim( $atts['height'] ) : '100dvh';
if ( ! preg_match( '/^\d+(?:\.\d+)?(?:px|vh|dvh|svh|rem|%)$/i', $gear_engine_chat_height ) ) {
	$gear_engine_chat_height = '100dvh';
}

$gear_engine_mode_class = $gear_engine_is_fullscreen ? 'fysio-app-container--fullscreen' : 'fysio-app-container--embedded';
$gear_engine_style_attr = '';
if ( ! $gear_engine_is_fullscreen && '100dvh' !== $gear_engine_chat_height ) {
	$gear_engine_style_attr = ' style="--fysio-chat-height: ' . esc_attr( $gear_engine_chat_height ) . ';"';
}

$gear_engine_home_url          = function_exists( 'home_url' ) ? home_url( '/' ) : '/';
$gear_engine_raw_back          = isset( $atts['back_url'] ) && is_string( $atts['back_url'] ) ? trim( $atts['back_url'] ) : '';
$gear_engine_has_explicit_back = '' !== $gear_engine_raw_back;
$gear_engine_back_url          = $gear_engine_has_explicit_back ? $gear_engine_raw_back : $gear_engine_home_url;
?>
<div id="print-container" class="hidden"></div>

<div class="fysio-app-container <?php echo esc_attr( $gear_engine_mode_class ); ?> w-full bg-[#F8FAFC]" data-fullscreen="<?php echo $gear_engine_is_fullscreen ? 'true' : 'false'; ?>"<?php echo $gear_engine_style_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in construction above. ?>>
	
	<!-- Top App Bar -->
	<header id="fysio-chat-header" class="fysio-chat-header print-hidden">
		<div class="fysio-chat-header__inner">
			<div class="fysio-chat-header__left">
				<a id="fysio-back-link" href="<?php echo esc_url( $gear_engine_back_url ); ?>" class="fysio-header-btn fysio-header-btn--back" data-explicit-back="<?php echo $gear_engine_has_explicit_back ? 'true' : 'false'; ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M15 18l-6-6 6-6"/>
					</svg>
					<span><?php esc_html_e( 'Tilbake', 'gear-engine' ); ?></span>
				</a>
			</div>

			<a href="<?php echo esc_url( $gear_engine_home_url ); ?>" class="fysio-header-brand" aria-label="<?php echo esc_attr__( 'Fysionett – Digital Fysio', 'gear-engine' ); ?>">
				<span class="fysio-header-brand__wordmark">fysionett</span>
				<span class="fysio-header-brand__badge"><?php esc_html_e( 'Digital Fysio', 'gear-engine' ); ?></span>
			</a>

			<div class="fysio-chat-header__right">
				<button type="button" id="fysio-new-chat-btn" class="fysio-header-btn fysio-header-btn--new is-empty" title="<?php echo esc_attr__( 'Start ny samtale', 'gear-engine' ); ?>" aria-label="<?php echo esc_attr__( 'Start ny samtale', 'gear-engine' ); ?>">
					<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M12 20h9"/>
						<path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
					</svg>
					<span class="fysio-header-btn__label"><?php esc_html_e( 'Ny samtale', 'gear-engine' ); ?></span>
				</button>
			</div>
		</div>
	</header>

	<!-- Main Chat Scrollable Stream -->
	<main id="fysio-chat-scroll" class="fysio-chat-scroll overflow-y-auto no-scrollbar w-full flex flex-col items-center">
		<div class="fysio-chat-stream w-full px-4 sm:px-6 flex flex-col gap-6 relative" style="max-width: 760px;">
			
			<!-- Centered Empty-State Welcome Stage -->
			<div id="fysio-welcome-stage" class="fysio-welcome-stage print-hidden">
				<!-- Default Greeting -->
				<div id="default-greeting" class="fysio-welcome-greeting print-hidden message-enter">
					<div class="fysio-welcome-icon" aria-hidden="true">
						<svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
							<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
						</svg>
					</div>
					<h2 class="fysio-welcome-title"><?php esc_html_e( 'Hva kan jeg hjelpe deg med?', 'gear-engine' ); ?></h2>
					<p class="fysio-welcome-subtitle">
						<?php esc_html_e( 'Få faglige råd, skreddersydde øvelser, eller finn det perfekte utstyret lynraskt.', 'gear-engine' ); ?>
					</p>
				</div>
				
				<!-- 2x2 Material 3 Starter Cards -->
				<div id="quick-replies" class="fysio-starter-grid print-hidden">
					<button type="button" class="fysio-starter-card" data-prompt="<?php echo esc_attr__( 'Jeg har vondt et sted', 'gear-engine' ); ?>">
						<span class="fysio-starter-card__icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
						</span>
						<span class="fysio-starter-card__body">
							<span class="fysio-starter-card__title"><?php esc_html_e( 'Jeg har vondt et sted', 'gear-engine' ); ?></span>
							<span class="fysio-starter-card__sub"><?php esc_html_e( 'Få vurdering og konkrete råd', 'gear-engine' ); ?></span>
						</span>
					</button>
					<button type="button" class="fysio-starter-card" data-prompt="<?php echo esc_attr__( 'Lag treningsprogram', 'gear-engine' ); ?>">
						<span class="fysio-starter-card__icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
						</span>
						<span class="fysio-starter-card__body">
							<span class="fysio-starter-card__title"><?php esc_html_e( 'Lag treningsprogram', 'gear-engine' ); ?></span>
							<span class="fysio-starter-card__sub"><?php esc_html_e( 'Skreddersydde øvelser med video', 'gear-engine' ); ?></span>
						</span>
					</button>
					<button type="button" class="fysio-starter-card" data-prompt="<?php echo esc_attr__( 'Finn riktig treningsutstyr', 'gear-engine' ); ?>">
						<span class="fysio-starter-card__icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 6.5h11M6.5 17.5h11M4 10v4M20 10v4M7 8v8M17 8v8"/></svg>
						</span>
						<span class="fysio-starter-card__body">
							<span class="fysio-starter-card__title"><?php esc_html_e( 'Finn riktig treningsutstyr', 'gear-engine' ); ?></span>
							<span class="fysio-starter-card__sub"><?php esc_html_e( 'Sammenlign produkter og priser', 'gear-engine' ); ?></span>
						</span>
					</button>
					<button type="button" class="fysio-starter-card" data-prompt="<?php echo esc_attr__( 'Finn en fysioterapeut', 'gear-engine' ); ?>">
						<span class="fysio-starter-card__icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
						</span>
						<span class="fysio-starter-card__body">
							<span class="fysio-starter-card__title"><?php esc_html_e( 'Finn en fysioterapeut', 'gear-engine' ); ?></span>
							<span class="fysio-starter-card__sub"><?php esc_html_e( 'Klinikker i nærheten av deg', 'gear-engine' ); ?></span>
						</span>
					</button>
				</div>
			</div>

			<!-- Dynamic Messages Injection Container -->
			<div id="fysio-message-container" class="flex flex-col gap-6 w-full pb-2" role="log" aria-live="polite"></div>
			
			<!-- Typing Animated Indicator -->
			<div id="fysio-typing" class="print-hidden hidden message-enter self-start" style="display: none !important;">
				<div class="flex gap-1.5 items-center fysio-typing-box" style="padding: 4px 2px !important; display: flex !important; align-items: center !important; gap: 6px !important; background: transparent !important; border: none !important; box-shadow: none !important;">
					<div class="typing-dot" style="width: 7px !important; height: 7px !important; min-width: 7px !important; min-height: 7px !important; background-color: #9ca3af !important; border-radius: 50% !important; display: inline-block !important;"></div>
					<div class="typing-dot" style="width: 7px !important; height: 7px !important; min-width: 7px !important; min-height: 7px !important; background-color: #9ca3af !important; border-radius: 50% !important; display: inline-block !important;"></div>
					<div class="typing-dot" style="width: 7px !important; height: 7px !important; min-width: 7px !important; min-height: 7px !important; background-color: #9ca3af !important; border-radius: 50% !important; display: inline-block !important;"></div>
					<span id="fysio-typing-label" class="fysio-typing-label"></span>
				</div>
			</div>
			
			<div id="fysio-scroll-anchor" class="h-10 w-full shrink-0"></div>
		</div>
	</main>

	<!-- Input Floating Pill Bar (Material 3 Omnisearch-aligned with Speech-to-Text Mic) -->
	<footer class="fysio-chat-footer print-hidden">
		<button type="button" id="fysio-scroll-bottom-btn" class="fysio-scroll-bottom-btn print-hidden" aria-label="<?php echo esc_attr__( 'Hopp til siste melding', 'gear-engine' ); ?>" title="<?php echo esc_attr__( 'Hopp til bunnen', 'gear-engine' ); ?>">
			<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M12 5v14M19 12l-7 7-7-7"/>
			</svg>
		</button>
		<div class="fysio-chat-footer__inner">
			<form id="fysio-form" class="w-full m-0 p-0" style="margin: 0 !important; padding: 0 !important; width: 100% !important;">
				<div class="fysio-input-bar">
					<textarea id="fysio-input" rows="1" placeholder="<?php echo esc_attr__( 'Beskriv plagene dine eller spør om øvelser og utstyr...', 'gear-engine' ); ?>" aria-label="<?php echo esc_attr__( 'Melding til Digital Fysio', 'gear-engine' ); ?>"
						class="w-full bg-transparent border-none outline-none resize-none m-0 min-h-[44px] max-h-[120px] no-scrollbar"></textarea>

					<div class="fysio-input-actions">
						<button id="fysio-mic-btn" type="button" class="fysio-mic-btn" aria-label="<?php echo esc_attr__( 'Snakk inn melding', 'gear-engine' ); ?>" title="<?php echo esc_attr__( 'Snakk inn melding', 'gear-engine' ); ?>">
							<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false">
								<path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm-1-9c0-.55.45-1 1-1s1 .45 1 1v6c0 .55-.45 1-1 1s-1-.45-1-1V5zm6 6c0 2.76-2.24 5-5 5s-5-2.24-5-5H5c0 3.53 2.61 6.43 6 6.92V21h2v-3.08c3.39-.49 6-3.39 6-6.92h-2z"/>
							</svg>
						</button>

						<button id="fysio-send-btn" type="submit" aria-label="<?php echo esc_attr__( 'Send melding', 'gear-engine' ); ?>" title="<?php echo esc_attr__( 'Send melding', 'gear-engine' ); ?>" aria-disabled="true"
							class="fysio-send-disabled w-[40px] h-[40px] rounded-full flex items-center justify-center shrink-0 transition-all cursor-pointer">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M12 19V5M5 12l7-7 7 7"/>
							</svg>
						</button>
					</div>
				</div>
			</form>
			<p class="fysio-chat-disclaimer"><?php esc_html_e( 'AI-veiledning erstatter ikke lege eller fysioterapeut. Chathistorikk lagres ikke hos oss – ikke del personnummer. Ved akutt fare, ring 113 / legevakt 116 117.', 'gear-engine' ); ?></p>
		</div>
	</footer>

	<!-- MODAL FOR EXORLIVE / ØVELSER -->
	<div id="fysio-modal-overlay" class="hidden print-hidden fixed inset-0 z-[9999] bg-[#1A2A3A]/90 backdrop-blur-md flex items-center justify-center sm:p-6 transition-all">
		<div class="fysio-modal-enter bg-[#f9fafb] w-full h-full sm:h-[85vh] sm:max-h-[85vh] sm:max-w-md sm:rounded-[2rem] shadow-2xl flex flex-col overflow-hidden relative">
			
			<button type="button" onclick="window.print()" class="fysio-icon-btn absolute top-4 right-16 w-9 h-9 bg-white shadow-sm hover:bg-gray-100 rounded-full flex items-center justify-center text-[#1A2A3A] transition-colors z-20" style="background-color: white !important;" title="Skriv ut øvelser">
				<i class="fa-solid fa-print text-sm"></i>
			</button>
			<button type="button" onclick="window.closeModal()" class="fysio-icon-btn absolute top-4 right-4 w-9 h-9 bg-gray-100 shadow-sm hover:bg-gray-200 rounded-full flex items-center justify-center text-gray-500 transition-colors z-20" style="background-color: #f3f4f6 !important;" title="Lukk">
				<i class="fa-solid fa-times text-lg"></i>
			</button>
			
			<div class="bg-white px-6 pt-6 pb-4 border-b border-gray-100 shrink-0">
				<p style="font-size: 10px !important; text-transform: uppercase !important; letter-spacing: 0.06em !important; line-height: 1.35 !important; padding-right: 6.5rem !important; color: #00A878 !important; font-weight: 700 !important; margin: 0 0 4px 0 !important;" id="modal-hoved-tittel">Klinisk protokoll</p>
				<h2 id="modal-undertittel" style="font-size: 18px !important; font-weight: 700 !important; color: #1A2A3A !important; margin: 0 !important; padding-right: 6.5rem !important; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Treningsprogram</h2>
			</div>
			<div class="fysio-modal-progress-track" aria-hidden="true">
				<div id="modal-progress-fill" class="fysio-modal-progress-fill" style="width: 100%;"></div>
			</div>
			
			<div id="modal-tabs-container" class="bg-white px-4 py-3 border-b border-gray-200 shrink-0">
				<div id="modal-tabs" class="flex gap-2 overflow-x-auto no-scrollbar pb-1"></div>
			</div>
			
			<div id="modal-content-area" class="p-5 sm:p-6 flex flex-col overflow-y-auto no-scrollbar flex-grow fade-in-content relative">
				<div class="absolute top-4 right-5 text-[10px] font-bold text-gray-400 uppercase tracking-widest bg-white/80 px-2 py-1 rounded-md z-10" id="modal-step-indicator">1/1</div>
				
				<div id="modal-video-container" class="w-full aspect-video bg-white rounded-lg border border-gray-200 overflow-hidden relative flex items-center justify-center mb-5 shrink-0 shadow-sm safari-clip-fix">
					<img id="modal-video-thumb" src="" alt="Øvelsesbilde" class="absolute inset-0 w-full h-full object-cover z-0" referrerpolicy="no-referrer">
					<div id="video-hint-overlay" class="hidden absolute top-3 left-3 z-30 pointer-events-none transition-opacity duration-1000">
						<div class="bg-[#1A2A3A]/85 text-white text-[11px] px-3 py-1.5 rounded-md font-medium tracking-wide backdrop-blur-sm shadow-md flex items-center gap-1.5 border border-white/10">
							<i class="fa-solid fa-play text-[#00A878] animate-pulse"></i> Trykk for å spille
						</div>
					</div>
					<div id="modal-play-overlay" class="hidden absolute inset-0 items-center justify-center z-10 bg-black/15 hover:bg-black/30 transition-colors cursor-pointer group">
						<div class="play-circle-fix shadow-lg group-hover:scale-110 transition-transform">
							<i class="fa-solid fa-play text-white text-2xl ml-1"></i>
						</div>
					</div>
					<div id="modal-video-player" class="hidden absolute inset-0 w-full h-full bg-white z-20 overflow-hidden"></div>
				</div>
				<a id="modal-video-attribution" class="hidden -mt-3 mb-5 text-xs text-gray-500 underline" href="https://www.exorlive.com/no/ovelser-i-exorlive" target="_blank" rel="noopener noreferrer">Øvelse og video levert av ExorLive</a>
				
				<h3 id="modal-ex-title" style="font-size: 20px !important; font-weight: 700 !important; color: #1A2A3A !important; margin-bottom: 12px !important; line-height: 1.2 !important;">Navn</h3>
				<div id="modal-ex-reps-container" class="fysio-modal-pills mb-4">
					<span id="modal-ex-reps" class="fysio-pill fysio-pill--reps"></span>
					<span id="modal-ex-meta-pills" class="fysio-modal-meta-pills"></span>
				</div>
				
				<div class="fysio-modal-instructions-card shrink-0">
					<h4 class="fysio-modal-instructions-title">Slik gjør du</h4>
					<div id="modal-ex-desc" class="m-0"></div>
				</div>

				<div id="modal-ex-rationale-container" class="hidden mt-4 fysio-modal-rationale">
					<div class="fysio-modal-rationale__title"><i class="fa-solid fa-stethoscope" style="color: #00A878;"></i> Hvorfor denne øvelsen</div>
					<p id="modal-ex-rationale-text" class="fysio-modal-rationale__text"></p>
				</div>

				<div id="modal-ex-equipment-container" class="hidden mt-4 fysio-modal-equipment">
					<div class="fysio-modal-equipment__title"><i class="fa-solid fa-dumbbell" style="color: #00A878;"></i> Utstyr & hjemmealternativ</div>
					<div id="modal-ex-equipment-list" class="fysio-modal-equipment__list"></div>
				</div>

				<div id="modal-ex-phase-container" class="hidden mt-4 bg-[#f8fafc] border border-gray-200 border-l-4 border-l-[#1A2A3A] px-4 pt-3 pb-4 rounded-xl shadow-sm shrink-0">
					<h4 id="modal-ex-phase-title" style="font-size: 12px !important; font-weight: 700 !important; color: #1f2937 !important; text-transform: uppercase !important; letter-spacing: 0.05em !important; margin-bottom: 4px !important; display: flex !important; align-items: center !important; gap: 6px !important;"></h4>
					<p id="modal-ex-phase-text" style="font-size: 14px !important; color: #374151 !important; margin: 0 !important; font-weight: 500 !important; line-height: 1.5 !important;"></p>
				</div>
			</div>
			
			<div class="bg-white p-4 border-t border-gray-100 shrink-0 shadow-[0_-4px_10px_rgba(0,0,0,0.02)]" style="padding-bottom: max(1rem, env(safe-area-inset-bottom));">
				<div class="flex gap-3">
					<button type="button" id="btn-prev" onclick="prevExercise()" class="w-12 h-12 rounded-full flex items-center justify-center transition-colors flex-shrink-0 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"><i class="fa-solid fa-chevron-left"></i></button>
					<button type="button" id="btn-next" onclick="nextExercise()" class="flex-1 font-bold py-3 px-6 rounded-full tracking-wide text-[14px] shadow-sm transition-colors flex justify-center items-center gap-2 cursor-pointer"><span>Neste</span> <i class="fa-solid fa-chevron-right text-xs"></i></button>
					<button type="button" id="btn-finish" onclick="closeModal()" class="hidden flex-1 font-bold py-3 px-6 rounded-full tracking-wide text-[14px] shadow-sm transition-colors justify-center items-center gap-2 cursor-pointer"><i class="fa-solid fa-check-circle"></i> Fullfør økten</button>
				</div>
			</div>
		</div>
	</div>

	<!-- TEMPLATES FOR DYNAMIC CARDS -->
	<div id="tpl-grid" style="display:none;">
		<div class="fysio-deal-section mt-4 w-full max-w-full">
			<div class="fysio-deal-head">
				<h3 class="fysio-grid-title">{GRID_TITTEL}</h3>
				<span class="fysio-sponsored-note"><?php echo esc_html__( 'Sponsede lenker', 'gear-engine' ); ?></span>
			</div>
			<div class="fysio-grid-container w-full">{GRID_ITEMS}</div>
		</div>
	</div>
	
	<div id="tpl-grid-item" style="display:none;">
		<a href="{URL}" target="_blank" rel="sponsored nofollow noopener" class="fysio-fp-deal-card">
			<div class="fysio-fp-deal-card__media">
				{RABATT_PILL}
				<img src="{BILDE_URL}" alt="{TITTEL}" referrerpolicy="no-referrer" loading="lazy" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB2aWV3Qm94PSIwIDAgMzAwIDMwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KICA8cmVjdCB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwMCIgZmlsbD0iI2YzZjRmNiIvPgogIDxyZWN0IHg9IjgwIiB5PSIxNDAiIHdpZHRoPSIxNDAiIGhlaWdodD0iMjAiIHJ4PSIxMCIgZmlsbD0iI2QxZDVkYiIvPgogIDxyZWN0IHg9IjYwIiB5PSIxMjAiIHdpZHRoPSIzMCIgaGVpZ2h0PSI2MCIgcng9IjgiIGZpbGw9IiM5Y2EzYWYiLz4KICA8cmVjdCB4PSI0MCIgeT0iMTMwIiB3aWR0aD0iMjUiIGhlaWdodD0iNDAiIHJ4PSI2IiBmaWxsPSIjNmI3MjgwIi8+CiAgPHJlY3QgeD0iMjEwIiB5PSIxMjAiIHdpZHRoPSIzMCIgaGVpZ2h0PSI2MCIgcng9IjgiIGZpbGw9IiM5Y2EzYWYiLz4KICA8cmVjdCB4PSIyMzUiIHk9IjEzMCIgd2lkdGg9IjI1IiBoZWlnaHQ9IjQwIiByeD0iNiIgZmlsbD0iIzZiNzI4MCIvPgogIDx0ZXh0IHg9IjE1MCIgeT0iMjMwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmb250LWZhbWlseT0ic2Fucy1zZXJpZiIgZm9udC1zaXplPSIxOCIgZmlsbD0iIzljYTNhZiIgZm9udC13ZWlnaHQ9IjYwMCI+UHJvZHVrdGJpbGRlPC90ZXh0PgogIDx0ZXh0IHg9IjE1MCIgeT0iMjUyIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmb250LWZhbWlseT0ic2Fucy1zZXJpZiIgZm9udC1zaXplPSIxMyIgZmlsbD0iI2M0YzlkMCI+bWFuZ2xlcjwvdGV4dD4KPC9zdmc+'">
			</div>
			<div class="fysio-fp-deal-card__title">{TITTEL}</div>
			<div class="fysio-fp-deal-card__price-row">
				<span class="fysio-fp-deal-card__price">{PRIS}</span>{FORPRIS_HTML}
			</div>
			<div class="fysio-fp-deal-card__meta-row">
				{SPAR_HTML}
				<span class="fysio-fp-deal-card__merchant">
					<span class="fysio-fp-deal-card__merchant-name">{BUTIKK}</span>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/></svg>
				</span>
			</div>
		</a>
	</div>

	<div id="tpl-exorlive-btn" style="display:none;">
		<div class="mt-3 print-hidden">
			<button type="button" data-modal-index="{INDEX}" class="fysio-exorlive-btn fysio-open-modal shadow-md transition-all flex items-center justify-between gap-4 w-full sm:max-w-[420px] group cursor-pointer hover:scale-[1.01]" style="border-radius: 1rem !important; padding: 1rem 1.35rem !important;">
				<div class="flex items-center gap-3.5 min-w-0 flex-1">
					<div class="w-10 h-10 rounded-full shrink-0 flex items-center justify-center shadow-inner group-hover:scale-105 transition-transform" style="background-color: #00A878 !important;">
						<i class="fa-solid fa-play ml-0.5"></i>
					</div>
					<div class="text-left min-w-0">
						<span class="fysio-exorlive-subtitle block text-[10px] uppercase tracking-wider mb-0.5">{SUBTITLE}</span>
						<span class="fysio-exorlive-title block leading-tight line-clamp-1" style="font-size: 15px !important; font-weight: 700 !important;">{TITTEL}</span>
					</div>
				</div>
				<i class="fa-solid fa-chevron-right ml-2 shrink-0"></i>
			</button>
		</div>
	</div>

	<div id="tpl-lite-kort" style="display:none;">
		<div class="fysio-deal-section mt-3 w-full sm:w-[340px] max-w-full relative">
			<a href="{URL}" target="_blank" rel="sponsored nofollow noopener" class="fysio-fp-deal-card">
				<div class="fysio-fp-deal-card__media">
					{RABATT_PILL_LITE}
					<img src="{BILDE_URL}" alt="{TITTEL}" referrerpolicy="no-referrer" loading="lazy" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB2aWV3Qm94PSIwIDAgMzAwIDMwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KICA8cmVjdCB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwMCIgZmlsbD0iI2YzZjRmNiIvPgogIDxyZWN0IHg9IjgwIiB5PSIxNDAiIHdpZHRoPSIxNDAiIGhlaWdodD0iMjAiIHJ4PSIxMCIgZmlsbD0iI2QxZDVkYiIvPgogIDxyZWN0IHg9IjYwIiB5PSIxMjAiIHdpZHRoPSIzMCIgaGVpZ2h0PSI2MCIgcng9IjgiIGZpbGw9IiM5Y2EzYWYiLz4KICA8cmVjdCB4PSI0MCIgeT0iMTMwIiB3aWR0aD0iMjUiIGhlaWdodD0iNDAiIHJ4PSI2IiBmaWxsPSIjNmI3MjgwIi8+CiAgPHJlY3QgeD0iMjEwIiB5PSIxMjAiIHdpZHRoPSIzMCIgaGVpZ2h0PSI2MCIgcng9IjgiIGZpbGw9IiM5Y2EzYWYiLz4KICA8cmVjdCB4PSIyMzUiIHk9IjEzMCIgd2lkdGg9IjI1IiBoZWlnaHQ9IjQwIiByeD0iNiIgZmlsbD0iIzZiNzI4MCIvPgogIDx0ZXh0IHg9IjE1MCIgeT0iMjMwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmb250LWZhbWlseT0ic2Fucy1zZXJpZiIgZm9udC1zaXplPSIxOCIgZmlsbD0iIzljYTNhZiIgZm9udC13ZWlnaHQ9IjYwMCI+UHJvZHVrdGJpbGRlPC90ZXh0PgogIDx0ZXh0IHg9IjE1MCIgeT0iMjUyIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmb250LWZhbWlseT0ic2Fucy1zZXJpZiIgZm9udC1zaXplPSIxMyIgZmlsbD0iI2M0YzlkMCI+bWFuZ2xlcjwvdGV4dD4KPC9zdmc+'">
				</div>
				<div class="fysio-fp-deal-card__title">{TITTEL}</div>
				<p class="fysio-fp-deal-card__desc">{BESKRIVELSE}</p>
				<div class="fysio-fp-deal-card__price-row">
					<span class="fysio-fp-deal-card__price">{PRIS}</span>{FORPRIS_HTML}
				</div>
				<div class="fysio-fp-deal-card__meta-row">
					{SPAR_HTML}
					<span class="fysio-fp-deal-card__merchant">
						<span class="fysio-fp-deal-card__merchant-name">{BUTIKK}</span>
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/></svg>
					</span>
				</div>
			</a>
			<span class="fysio-sponsored-note fysio-sponsored-note--bottom"><?php echo esc_html__( 'Sponset lenke', 'gear-engine' ); ?></span>
		</div>
	</div>

	<template id="tpl-klinikk-liste">
		<div class="fysio-clinic-card group">
			<div class="fysio-clinic-card__media">
				<img src="{BILDE_URL}" alt="{TITTEL}" referrerpolicy="no-referrer" loading="lazy" class="fysio-clinic-card__img" onerror="this.onerror=null;this.src='data:image/svg+xml;base64,PHN2ZyB2aWV3Qm94PSIwIDAgMzAwIDMwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KICA8ZGVmcz4KICAgIDxsaW5lYXJHcmFkaWVudCBpZD0iYmciIHgxPSIwIiB5MT0iMCIgeDI9IjAiIHkyPSIxIj4KICAgICAgPHN0b3Agb2Zmc2V0PSIwJSIgc3RvcC1jb2xvcj0iI2Q0ZWFkZiIvPgogICAgICA8c3RvcCBvZmZzZXQ9IjEwMCUiIHN0b3AtY29sb3I9IiNiOGQ5YzgiLz4KICAgIDwvbGluZWFyR3JhZGllbnQ+CiAgPC9kZWZzPgogIDxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMzAwIiBmaWxsPSJ1cmwoI2JnKSIvPgogIDxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMTYwIiBmaWxsPSIjYzhlNGQ4Ii8+CiAgPCEtLSBidWlsZGluZyAtLT4KICA8cmVjdCB4PSI1NSIgeT0iMTIwIiB3aWR0aD0iMTkwIiBoZWlnaHQ9IjE1MCIgcng9IjYiIGZpbGw9IiNlOGY0ZWQiLz4KICA8cmVjdCB4PSI1NSIgeT0iMTIwIiB3aWR0aD0iMTkwIiBoZWlnaHQ9IjMwIiBmaWxsPSIjYjBkMGJlIi8+CiAgPCEtLSB3aW5kb3dzIHJvdyAxIC0tPgogIDxyZWN0IHg9Ijc1IiB5PSIxNjIiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjg1Ii8+CiAgPHJlY3QgeD0iMTMwIiB5PSIxNjIiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjg1Ii8+CiAgPHJlY3QgeD0iMTg1IiB5PSIxNjIiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjg1Ii8+CiAgPCEtLSB3aW5kb3dzIHJvdyAyIC0tPgogIDxyZWN0IHg9Ijc1IiB5PSIyMDgiIHdpZHRoPSI0MCIgaGVpZ2h0PSIzNCIgcng9IjUiIGZpbGw9IndoaXRlIiBvcGFjaXR5PSIwLjciLz4KICA8cmVjdCB4PSIxODUiIHk9IjIwOCIgd2lkdGg9IjQwIiBoZWlnaHQ9IjM0IiByeD0iNSIgZmlsbD0id2hpdGUiIG9wYWNpdHk9IjAuNyIvPgogIDwhLS0gZG9vciAtLT4KICA8cmVjdCB4PSIxMTgiIHk9IjIxMCIgd2lkdGg9IjY0IiBoZWlnaHQ9IjYwIiByeD0iNSIgZmlsbD0id2hpdGUiIG9wYWNpdHk9IjAuNzUiLz4KICA8IS0tIG1lZGljYWwgY3Jvc3MgY2lyY2xlIC0tPgogIDxjaXJjbGUgY3g9IjE1MCIgY3k9IjEwOCIgcj0iNDQiIGZpbGw9IiMwMEE4NzgiLz4KICA8cmVjdCB4PSIxMzgiIHk9Ijg4IiB3aWR0aD0iMjQiIGhlaWdodD0iNDAiIHJ4PSI1IiBmaWxsPSJ3aGl0ZSIvPgogIDxyZWN0IHg9IjEyOCIgeT0iOTgiIHdpZHRoPSI0NCIgaGVpZ2h0PSIyMCIgcng9IjUiIGZpbGw9IndoaXRlIi8+CiAgPCEtLSBncm91bmQgLS0+CiAgPHJlY3QgeD0iMCIgeT0iMjcwIiB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwIiBmaWxsPSIjOWRjOGIwIi8+Cjwvc3ZnPg=='">
			</div>
			<div class="fysio-clinic-card__body">
				<h4 class="fysio-clinic-card__title">{TITTEL}</h4>
				<div class="fysio-clinic-card__meta">
					<span class="fysio-clinic-card__rating">
						<i class="fa-solid fa-star" aria-hidden="true"></i> {RATING}
					</span>
					<span class="fysio-clinic-card__dot" aria-hidden="true">•</span>
					<span class="fysio-clinic-card__role">Fysioterapeut</span>
				</div>
				<div class="fysio-clinic-card__address">
					<i class="fa-solid fa-location-dot" aria-hidden="true"></i>
					<span>{ADRESSE}</span>
				</div>
			</div>
			<div class="fysio-clinic-card__actions">
				{PHONE_BTN}
				<a href="{URL}" target="_blank" rel="noopener" class="fysio-clinic-btn fysio-clinic-btn--route" title="Vis rute">
					<i class="fa-solid fa-location-arrow" aria-hidden="true"></i>
				</a>
			</div>
		</div>
	</template>

	<div id="tpl-artikler" style="display:none;">
		<div class="fysio-articles-section">
			<div class="fysio-articles-head">
				<i class="fa-regular fa-newspaper" style="color: #00A878;"></i>
				<span><?php echo esc_html__( 'Les mer på Fysionett', 'gear-engine' ); ?></span>
			</div>
			<div class="fysio-articles-list">{ARTIKKEL_ITEMS}</div>
		</div>
	</div>

	<div id="tpl-artikkel-item" style="display:none;">
		<a href="{URL}" target="_blank" rel="noopener" class="fysio-article-card">
			<div class="fysio-article-card__body">
				<span class="fysio-article-card__title">{TITTEL}</span>
				<span class="fysio-article-card__excerpt">{UTDRAG}</span>
			</div>
			<span class="fysio-article-card__arrow" aria-hidden="true">
				<i class="fa-solid fa-arrow-up-right-from-square"></i>
			</span>
		</a>
	</div>

	<div id="tpl-stort-kort" style="display:none;">
		<div class="fysio-deal-section mt-3 w-full sm:w-[340px] max-w-full">
			<a href="{URL}" target="_blank" rel="sponsored nofollow noopener" class="fysio-fp-deal-card">
				<div class="fysio-fp-deal-card__media">
					{RABATT_PILL}
					<img src="{BILDE_URL}" alt="{TITTEL}" referrerpolicy="no-referrer" loading="lazy" onerror="this.style.backgroundColor='#f9fafb'; this.src=''">
				</div>
				<div class="fysio-fp-deal-card__title">{TITTEL}</div>
				<p class="fysio-fp-deal-card__desc">{BESKRIVELSE}</p>
				<div class="fysio-fp-deal-card__price-row">
					<span class="fysio-fp-deal-card__price">{PRIS}</span>{FORPRIS_HTML}
				</div>
				<div class="fysio-fp-deal-card__meta-row">
					{SPAR_HTML}
					<span class="fysio-fp-deal-card__merchant">
						<span class="fysio-fp-deal-card__merchant-name">{BUTIKK}</span>
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/></svg>
					</span>
				</div>
			</a>
			<span class="fysio-sponsored-note fysio-sponsored-note--bottom"><?php echo esc_html__( 'Sponset lenke', 'gear-engine' ); ?></span>
		</div>
	</div>
	
	<!-- TRIAGE RESULTAT -->
	<div id="tpl-triage-result" style="display:none;">
		<div class="flex flex-col mt-5 w-full max-w-full relative fade-in-content mb-3 print-hidden">
			<div class="bg-white rounded-[1.5rem] p-5 sm:p-6 shadow-sm border border-gray-100 mb-4">
				<div class="flex flex-wrap items-center justify-between gap-2 mb-3">
					<span class="text-white text-[10px] font-bold uppercase tracking-widest px-3 py-1 rounded-full inline-flex items-center gap-1.5" style="background-color: #1A2A3A !important;">
						<i class="fa-solid fa-check text-[#00A878]"></i> Vurdering fullført
					</span>
					<div class="flex flex-wrap gap-2 text-[11px] font-bold uppercase tracking-wider">
						<span class="bg-gray-50 border border-gray-200 text-gray-600 px-3 py-1 rounded-full">{KATEGORI}</span>
						<span class="bg-{SEV_BG} text-{SEV_TEXT} px-3 py-1 rounded-full inline-flex items-center gap-1.5">
							<span class="w-2 h-2 rounded-full bg-{SEV_TEXT}"></span> Alvorlighet: {ALVORLIGHET}
						</span>
					</div>
				</div>
				<h2 style="font-size: 22px !important; font-weight: 800 !important; color: #1A2A3A !important; margin: 0 0 14px 0 !important; text-align: left !important; line-height: 1.25 !important;">{TITTEL}</h2>
				<div class="pt-4 border-t border-gray-100">
					<h3 style="font-size: 15px !important; font-weight: 700 !important; color: #1A2A3A !important; margin-bottom: 8px !important;">Hva betyr dette?</h3>
					<div style="font-size: 14px !important; color: #4b5563 !important; line-height: 1.6 !important; margin: 0 !important;">{FORKLARING}</div>
					{DIFFERENSIAL_HTML}
				</div>
			</div>

			<div class="rounded-[1.5rem] p-6 shadow-md mb-4 relative overflow-hidden text-white" style="background-color: #1A2A3A !important;">
				<div class="absolute -right-12 -top-12 w-48 h-48 border-[24px] border-white/5 rounded-full pointer-events-none"></div>
				<div class="absolute -right-4 -top-4 w-28 h-28 border-[12px] border-white/5 rounded-full pointer-events-none"></div>
				<h3 style="font-size: 19px !important; font-weight: 700 !important; color: #ffffff !important; margin-bottom: 24px !important; position: relative; z-index: 10;">Din handlingsplan</h3>
				<div class="flex gap-4 mb-7 relative z-10">
					<div class="w-8 h-8 rounded-full text-white font-bold flex items-center justify-center text-[14px] flex-shrink-0 shadow-sm" style="background-color: #00A878 !important;">1</div>
					<div class="pt-1">
						<h4 style="font-size: 15px !important; font-weight: 700 !important; margin-bottom: 6px !important; color: #ffffff !important;">Dette bør du gjøre nå</h4>
						<div style="font-size: 14px !important; color: #bfdbfe !important; margin: 0 !important;">{TILTAK_NA}</div>
					</div>
					<div class="absolute left-[15px] top-[38px] bottom-[-34px] w-[2px] bg-white/15"></div>
				</div>
				<div class="flex gap-4 relative z-10">
					<div class="w-8 h-8 rounded-full bg-white text-[#1A2A3A] font-bold flex items-center justify-center text-[14px] flex-shrink-0 shadow-sm">2</div>
					<div class="pt-1">
						<h4 style="font-size: 15px !important; font-weight: 700 !important; margin-bottom: 6px !important; color: #ffffff !important;">Veien videre</h4>
						<div style="font-size: 14px !important; color: #bfdbfe !important; margin: 0 !important;">{TILTAK_VIDERE}</div>
					</div>
				</div>
			</div>

			<div class="bg-white border border-gray-200 rounded-[1.5rem] overflow-hidden shadow-sm mb-6 transition-all duration-300">
				<div class="p-4 sm:p-5 flex justify-between items-center cursor-pointer hover:bg-gray-50 transition-colors" onclick="this.nextElementSibling.classList.toggle('hidden'); this.querySelector('.fa-chevron-down').classList.toggle('rotate-180');">
					<div class="flex items-center gap-2.5 text-[14px] font-bold text-[#1A2A3A]"><i class="fa-solid fa-lock text-gray-400"></i> Vis klinisk notat</div>
					<div class="flex items-center gap-3">
						<span class="text-white text-[9px] uppercase tracking-widest px-2.5 py-1 rounded-full font-bold" style="background-color: #1A2A3A !important;">Helsepersonell</span>
						<i class="fa-solid fa-chevron-down text-gray-400 transition-transform text-sm"></i>
					</div>
				</div>
				<div class="hidden border-t border-gray-100 bg-gray-50/50 p-5 sm:p-6" id="clinical-note-{ID}">
					<div class="border-b border-gray-200 pb-4 mb-5 flex flex-col sm:flex-row sm:justify-between sm:items-end gap-3">
						<div>
							<h3 style="font-size: 18px !important; font-weight: 900 !important; color: #1A2A3A !important; margin: 0 !important;">KLINISK OPPSUMMERING</h3>
							<div class="flex flex-wrap gap-2 mt-2.5">
								<span class="bg-gray-200 text-gray-600 text-[10px] font-bold px-2 py-1 rounded uppercase tracking-wider">ID: {NOTE_ID}</span>
								<span class="bg-gray-200 text-gray-600 text-[10px] font-bold px-2 py-1 rounded uppercase tracking-wider">Algoritme: Digital Fysio</span>
							</div>
						</div>
						<div class="sm:text-right">
							<div class="text-[13px] font-bold text-[#1A2A3A]">{DATO}</div>
							<div class="text-[9px] text-gray-400 uppercase tracking-widest mt-0.5">Autogenerert utskrift</div>
						</div>
					</div>
					<div class="mb-6">
						<h4 style="font-size: 11px !important; font-weight: 700 !important; color: #1A2A3A !important; text-transform: uppercase !important; letter-spacing: 0.1em !important; margin-bottom: 12px !important; display: flex !important; align-items: center !important; gap: 8px !important;">
							<div class="w-2 h-2 rounded-full" style="background-color: #00A878 !important;"></div> 1. Anamnese (Pasientrapportert)
						</h4>
						<div class="bg-white border border-gray-200 rounded-xl overflow-hidden text-[13px] shadow-sm">{ANAMNESE_ROWS}</div>
					</div>
					<div class="mb-6">
						<h4 style="font-size: 11px !important; font-weight: 700 !important; color: #1A2A3A !important; text-transform: uppercase !important; letter-spacing: 0.1em !important; margin-bottom: 12px !important; display: flex !important; align-items: center !important; gap: 8px !important;">
							<div class="w-2 h-2 rounded-full" style="background-color: #00A878 !important;"></div> 2. Sikkerhet & Røde Flagg
						</h4>
						<div class="bg-{FLAG_BG} border border-{FLAG_BORDER} text-{FLAG_TEXT} p-4 rounded-xl text-[13px] flex items-start gap-3 shadow-sm">
							<i class="fa-solid {FLAG_ICON} mt-0.5 text-lg opacity-80"></i>
							<div class="font-medium leading-relaxed flex-1 min-w-0">{RODE_FLAGG}</div>
						</div>
					</div>
					<div>
						<h4 style="font-size: 11px !important; font-weight: 700 !important; color: #1A2A3A !important; text-transform: uppercase !important; letter-spacing: 0.1em !important; margin-bottom: 12px !important; display: flex !important; align-items: center !important; gap: 8px !important;">
							<div class="w-2 h-2 rounded-full" style="background-color: #00A878 !important;"></div> 3. Klinisk Vurdering (Arbeidshypotese)
						</h4>
						<div class="bg-white border border-gray-200 p-5 rounded-xl shadow-sm">
							<div style="font-size: 14px !important; font-weight: 700 !important; color: #1A2A3A !important; margin: 0 0 16px 0 !important;">{HYPOTESE}</div>
							<div class="flex flex-wrap gap-2.5">
								<span class="border border-gray-200 text-gray-600 text-[11px] font-bold px-2.5 py-1 rounded bg-gray-50 flex items-center gap-1.5"><span class="text-gray-400 font-normal">ICPC-2</span> {ICPC2}</span>
								<span class="border border-gray-200 text-gray-600 text-[11px] font-bold px-2.5 py-1 rounded bg-gray-50 flex items-center gap-1.5"><span class="text-gray-400 font-normal">ICD-10</span> {ICD10}</span>
							</div>
						</div>
					</div>
				</div>
			</div>

			<div class="flex gap-3 w-full">
				<button type="button" onclick="window.printClinicalNote('clinical-note-{ID}')" class="fysio-triage-primary flex-1 font-bold py-3.5 px-4 rounded-full text-[13px] transition-all shadow-sm hover:shadow flex justify-center items-center gap-2 cursor-pointer">
					<i class="fa-solid fa-print"></i> Skriv ut / Lagre
				</button>
				<button type="button" onclick="window.fysioSoftReset()" class="fysio-triage-secondary flex-1 font-bold py-3.5 px-4 rounded-full text-[13px] transition-all shadow-sm hover:shadow flex justify-center items-center gap-2 cursor-pointer">
					<i class="fa-solid fa-rotate-right"></i> Start på nytt
				</button>
			</div>
		</div>
	</div>

</div>
