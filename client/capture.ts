import { captureActivation, takeActivation } from '@fight-systems/react-foundation/account';

captureActivation(window, window.location, window.history);
if (window.location.protocol !== 'https:' || !window.isSecureContext) takeActivation(window).clear();
