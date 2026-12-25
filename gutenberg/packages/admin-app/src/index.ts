/*
 * Admin app shell: frame, router, ContentScreen, ErrorScreen, and bundle loader.
 * Exposed as `window.wp.adminApp` so split screen bundles share one shell instance.
 */
export * from '../../../routes/admin-app';
export { start } from '../../../routes/admin-screen/start';
