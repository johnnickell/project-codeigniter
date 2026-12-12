import { captureActivation, captureReset, takeActivation, takeReset } from '@fight-systems/react-foundation/account';

captureActivation(window, window.location, window.history);
captureReset(window, window.location, window.history);
if (window.location.protocol !== 'https:' || !window.isSecureContext) {
  takeActivation(window).clear();
  takeReset(window).clear();
}
