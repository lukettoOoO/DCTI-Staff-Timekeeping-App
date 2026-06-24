/**
 * shows a temporary toast message at the bottom right of the screen
 */
export function showToast(message: string): void {
	// create the toast element through dom manipulation
	const toast = document.createElement("div");
	toast.textContent = message;

	// style the toast element
	toast.style.position = "fixed";
	toast.style.bottom = "20px";
	toast.style.right = "20px";
	toast.style.background = "#333";
	toast.style.color = "white";
	toast.style.padding = "12px 18px";
	toast.style.borderRadius = "10px";
	toast.style.boxShadow = "0 4px 12px rgba(0,0,0,0.2)";
	toast.style.zIndex = "9999";
	toast.style.fontSize = "14px";
	toast.style.opacity = "0";
	toast.style.transition = "opacity 0.3s ease";

	// append the toast to the dom
	document.body.appendChild(toast);

	// start fade in animation
	setTimeout(() => {
		toast.style.opacity = "1";
	}, 10);

	// start fade out animation and remove after 3 seconds
	setTimeout(() => {
		toast.style.opacity = "0";
		setTimeout(() => {
			toast.remove();
		}, 300);
	}, 3000);
}
