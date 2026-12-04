import {
	showSuccess,
	showError,
	showWarning,
	showInfo,
	showConfirmation,
	type IDialogSeverity,
} from '@nextcloud/dialogs'

/**
 * Shows a Nextcloud native toast message (defaults to success styling).
 * @param message - The text message to display in the toast notification.
 */
export function showToast(message: string): void {
	showSuccess(message)
}

/**
 * Shows a Nextcloud native success toast notification.
 * @param message - The success message to display.
 */
export function showSuccessToast(message: string): void {
	showSuccess(message)
}

/**
 * Shows a Nextcloud native error toast notification.
 * @param message - The error message to display.
 */
export function showErrorToast(message: string): void {
	showError(message)
}

/**
 * Shows a Nextcloud native warning toast notification.
 * @param message - The warning message to display.
 */
export function showWarningToast(message: string): void {
	showWarning(message)
}

/**
 * Shows a Nextcloud native info toast notification.
 * @param message - The informational message to display.
 */
export function showInfoToast(message: string): void {
	showInfo(message)
}

/**
 * Opens a Nextcloud native confirmation dialog and resolves to true when confirmed.
 * @param options - Configuration options for the confirmation dialog.
 * @param options.title - Dialog heading/title.
 * @param options.message - Main confirmation body text.
 * @param options.confirmLabel - Optional custom label for the confirm button.
 * @param options.cancelLabel - Optional custom label for the cancel button.
 * @param options.severity - Optional Nextcloud dialog severity ('info' | 'warning' | 'error').
 * @return True if confirmed, false if rejected or closed.
 */
export async function confirmAction(options: {
	title: string
	message: string
	confirmLabel?: string
	cancelLabel?: string
	severity?: IDialogSeverity
}): Promise<boolean> {
	return showConfirmation({
		name: options.title,
		text: options.message,
		labelConfirm: options.confirmLabel ?? 'Confirm',
		labelReject: options.cancelLabel ?? 'Cancel',
		severity: options.severity ?? 'warning',
	})
}
