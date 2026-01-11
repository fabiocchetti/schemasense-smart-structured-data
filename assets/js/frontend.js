/**
 * Frontend JavaScript
 *
 * @package Smart_Structured_Data
 */

(function() {
	'use strict';

	/**
	 * Initialize when DOM is ready
	 */
	document.addEventListener('DOMContentLoaded', function() {
		initializeFAQ();
	});

	/**
	 * Initialize FAQ functionality
	 */
	function initializeFAQ() {
		const faqWrappers = document.querySelectorAll('[data-schsmst-question]');
		
		if (!faqWrappers.length) {
			return;
		}

		faqWrappers.forEach(function(wrapper) {
			const header = wrapper.querySelector('.schsmst-question-header');
			const answerWrapper = wrapper.querySelector('.schsmst-answer-wrapper');
			
			if (!header || !answerWrapper) {
				return;
			}

			// Set initial state (collapsed)
			wrapper.classList.remove('schsmst-open');
			
			// Add click event
			header.addEventListener('click', function() {
				toggleAnswer(wrapper, answerWrapper);
			});

			// Add keyboard support
			header.setAttribute('tabindex', '0');
			header.setAttribute('role', 'button');
			header.setAttribute('aria-expanded', 'false');
			
			header.addEventListener('keydown', function(e) {
				// Enter or Space key
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					toggleAnswer(wrapper, answerWrapper);
				}
			});
		});
	}

	/**
	 * Toggle answer visibility
	 */
	function toggleAnswer(wrapper, answerWrapper) {
		const isOpen = wrapper.classList.contains('schsmst-open');
		const header = wrapper.querySelector('.schsmst-question-header');
		
		if (isOpen) {
			// Close
			wrapper.classList.remove('schsmst-open');
			header.setAttribute('aria-expanded', 'false');
			
			// Animate closing
			const height = answerWrapper.scrollHeight;
			answerWrapper.style.maxHeight = height + 'px';
			
			// Force reflow
			void answerWrapper.offsetHeight;
			
			answerWrapper.style.maxHeight = '0';
		} else {
			// Open
			wrapper.classList.add('schsmst-open');
			header.setAttribute('aria-expanded', 'true');
			
			// Set initial state for animation
			answerWrapper.style.maxHeight = '0';
			
			// Force reflow
			void answerWrapper.offsetHeight;
			
			// Animate opening
			const height = answerWrapper.scrollHeight;
			answerWrapper.style.maxHeight = height + 'px';
			
			// Remove max-height after animation
			setTimeout(function() {
				if (wrapper.classList.contains('schsmst-open')) {
					answerWrapper.style.maxHeight = 'none';
				}
			}, 300);
		}
	}

	/**
	 * Handle window resize
	 */
	let resizeTimer;
	window.addEventListener('resize', function() {
		clearTimeout(resizeTimer);
		resizeTimer = setTimeout(function() {
			// Recalculate heights for open answers
			const openWrappers = document.querySelectorAll('[data-schsmst-question].schsmst-open');
			
			openWrappers.forEach(function(wrapper) {
				const answerWrapper = wrapper.querySelector('.schsmst-answer-wrapper');
				if (answerWrapper) {
					answerWrapper.style.maxHeight = 'none';
				}
			});
		}, 250);
	});
})();
