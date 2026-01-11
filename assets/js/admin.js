/**
 * Admin JavaScript
 *
 * @package Smart_Structured_Data
 */

(function() {
	'use strict';

	/**
	 * Initialize when DOM is ready
	 */
	document.addEventListener('DOMContentLoaded', function() {
		const scanButton = document.getElementById('schsmst-scan-all-posts');
		
		if (!scanButton) {
			return;
		}

		scanButton.addEventListener('click', handleScanClick);
	});

	/**
	 * Handle scan button click
	 */
	function handleScanClick(e) {
		e.preventDefault();

		if (!confirm(schsmstAdmin.strings.confirmScan)) {
			return;
		}

		startBatchScan();
	}

	/**
	 * Start batch scan
	 */
	function startBatchScan() {
		const scanButton = document.getElementById('schsmst-scan-all-posts');
		const progressContainer = document.getElementById('schsmst-progress-container');
		const progressFill = document.getElementById('schsmst-progress-fill');
		const progressText = document.getElementById('schsmst-progress-text');
		const completeDiv = document.getElementById('schsmst-scan-complete');

		// Disable button
		scanButton.disabled = true;
		scanButton.textContent = schsmstAdmin.strings.processing;

		// Show progress container
		progressContainer.style.display = 'block';
		completeDiv.style.display = 'none';

		// Reset progress
		progressFill.style.width = '0%';
		progressText.textContent = schsmstAdmin.strings.processing;

		// Start batch process
		fetch(schsmstAdmin.ajaxUrl, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded',
			},
			body: new URLSearchParams({
				action: 'ssd_start_batch_scan',
				nonce: schsmstAdmin.nonce,
			}),
		})
		.then(response => response.json())
		.then(data => {
			if (data.success) {
				processBatch();
			} else {
				showError(data.data.message || schsmstAdmin.strings.error);
			}
		})
		.catch(error => {
			console.error('Error:', error);
			showError(schsmstAdmin.strings.error);
		});
	}

	/**
	 * Process batch
	 */
	function processBatch() {
		const progressFill = document.getElementById('schsmst-progress-fill');
		const progressText = document.getElementById('schsmst-progress-text');

		fetch(schsmstAdmin.ajaxUrl, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded',
			},
			body: new URLSearchParams({
				action: 'ssd_process_batch',
				nonce: schsmstAdmin.nonce,
			}),
		})
		.then(response => response.json())
		.then(data => {
			if (data.success) {
				const { complete, offset, total, message } = data.data;

				// Update progress bar
				const percentage = total > 0 ? (offset / total * 100) : 0;
				progressFill.style.width = percentage + '%';
				progressText.textContent = message;

				if (complete) {
					completeBatchScan();
				} else {
					// Continue processing
					setTimeout(processBatch, 100);
				}
			} else {
				showError(data.data.message || schsmstAdmin.strings.error);
			}
		})
		.catch(error => {
			console.error('Error:', error);
			showError(schsmstAdmin.strings.error);
		});
	}

	/**
	 * Complete batch scan
	 */
	function completeBatchScan() {
		const scanButton = document.getElementById('schsmst-scan-all-posts');
		const progressContainer = document.getElementById('schsmst-progress-container');
		const completeDiv = document.getElementById('schsmst-scan-complete');

		// Hide progress
		progressContainer.style.display = 'none';

		// Show complete message
		completeDiv.style.display = 'block';

		// Re-enable button
		scanButton.disabled = false;
		scanButton.textContent = scanButton.getAttribute('data-original-text') || 
			'Scan All Existing Posts';
	}

	/**
	 * Show error message
	 */
	function showError(message) {
		const scanButton = document.getElementById('schsmst-scan-all-posts');
		const progressContainer = document.getElementById('schsmst-progress-container');

		alert(message);

		// Hide progress
		progressContainer.style.display = 'none';

		// Re-enable button
		scanButton.disabled = false;
		scanButton.textContent = scanButton.getAttribute('data-original-text') || 
			'Scan All Existing Posts';
	}
})();
