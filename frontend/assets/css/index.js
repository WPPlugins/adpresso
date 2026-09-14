// Debug-only bundle -> frontend/assets/css/build/adminbar-debug.css.
// Loaded only by RuntimeDebugger::enqueue_assets() when the debugger is active.
// The plugin ships NO always-on front-end stylesheet: per-render CSS is inlined
// (SSR label markup, FrontendAttributes) and per-placement-type CSS goes through
// wp_add_inline_style( 'adpresso-main-frontend', ... ) (a src-less carrier handle).
import './adminbar.scss';
