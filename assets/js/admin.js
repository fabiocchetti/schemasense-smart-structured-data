(function() {
	'use strict';

	document.addEventListener('DOMContentLoaded', function() {
		const scanPostsButton = document.getElementById('schsmst-scan-posts');
		const scanPagesButton = document.getElementById('schsmst-scan-pages');
		
		if (scanPostsButton) {
			scanPostsButton.addEventListener('click', handleScanClick);
		}
		
		if (scanPagesButton) {
			scanPagesButton.addEventListener('click', handleScanClick);
		}
	});

	function handleScanClick(e) {
		e.preventDefault();

		const postType = e.target.dataset.postType;
		const label = postType === 'post' ? 'posts' : 'pages';

		if (!confirm('Scan all ' + label + '?')) {
			return;
		}

		startBatchScan(postType, e.target);
	}

	function startBatchScan(postType, button) {
		const progressContainer = document.getElementById('schsmst-progress-container');
		const progressFill = document.getElementById('schsmst-progress-fill');
		const progressText = document.getElementById('schsmst-progress-text');
		const completeDiv = document.getElementById('schsmst-scan-complete');
		const scanPostsButton = document.getElementById('schsmst-scan-posts');
		const scanPagesButton = document.getElementById('schsmst-scan-pages');

		scanPostsButton.disabled = true;
		scanPagesButton.disabled = true;
		button.textContent = 'Processing...';

		progressContainer.style.display = 'block';
		completeDiv.style.display = 'none';

		progressFill.style.width = '0%';
		progressText.textContent = 'Starting...';

		fetch(schsmstAdmin.ajaxUrl, {
method: 'POST',
headers: {
'Content-Type': 'application/x-www-form-urlencoded',
},
body: new URLSearchParams({
action: 'schsmst_start_batch_scan',
nonce: schsmstAdmin.nonce,
post_type: postType
}),
})
		.then(response => response.json())
		.then(data => {
			if (data.success) {
				processBatch();
			} else {
				showError(data.data.message || 'Error');
			}
		})
		.catch(error => {
			console.error('Error:', error);
			showError('Error');
		});
	}

	function processBatch() {
		const progressFill = document.getElementById('schsmst-progress-fill');
		const progressText = document.getElementById('schsmst-progress-text');

		fetch(schsmstAdmin.ajaxUrl, {
method: 'POST',
headers: {
'Content-Type': 'application/x-www-form-urlencoded',
},
body: new URLSearchParams({
action: 'schsmst_process_batch',
nonce: schsmstAdmin.nonce,
}),
})
		.then(response => response.json())
		.then(data => {
			if (data.success) {
				const { complete, offset, total, message } = data.data;

				const percentage = total > 0 ? (offset / total * 100) : 0;
				progressFill.style.width = percentage + '%';
				progressText.textContent = message;

				if (complete) {
					completeBatchScan();
				} else {
					setTimeout(processBatch, 100);
				}
			} else {
				showError(data.data.message || 'Error');
			}
		})
		.catch(error => {
			console.error('Error:', error);
			showError('Error');
		});
	}

	function completeBatchScan() {
		const progressContainer = document.getElementById('schsmst-progress-container');
		const completeDiv = document.getElementById('schsmst-scan-complete');
		const scanPostsButton = document.getElementById('schsmst-scan-posts');
		const scanPagesButton = document.getElementById('schsmst-scan-pages');

		progressContainer.style.display = 'none';
		completeDiv.style.display = 'block';

		scanPostsButton.disabled = false;
		scanPagesButton.disabled = false;
		scanPostsButton.textContent = 'Scan All Posts';
		scanPagesButton.textContent = 'Scan All Pages';
	}

	function showError(message) {
		const progressContainer = document.getElementById('schsmst-progress-container');
		const scanPostsButton = document.getElementById('schsmst-scan-posts');
		const scanPagesButton = document.getElementById('schsmst-scan-pages');

		alert(message);

		progressContainer.style.display = 'none';

		scanPostsButton.disabled = false;
		scanPagesButton.disabled = false;
		scanPostsButton.textContent = 'Scan All Posts';
		scanPagesButton.textContent = 'Scan All Pages';
	}
})();
