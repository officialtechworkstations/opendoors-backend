<?php
require 'include/main_head.php';
if (adminSessionRole() !== 'Admin') { ?>
    <?php http_response_code(401); ?>
    <style>
        .loader-wrapper {
            display:none;
        }
    </style>
    <?php require 'auth.php';  exit(); ?>
<?php } ?>
<?php
require_once 'include/search_background.php';
$currentImage = (string) ($set['search_bg_image'] ?? '');
$currentUpdated = (string) ($set['search_bg_updated_at'] ?? '');
$serverLimit = searchBackgroundServerLimit();
?>
<link rel="stylesheet" type="text/css" href="assets/css/vendors/image-cropper.css">
<style>
	.sbg-stage { background: #f4f5f7; border-radius: 8px; min-height: 420px; display: flex; align-items: center; justify-content: center; overflow: hidden; }
	.sbg-stage img { display: block; max-width: 100%; max-height: 520px; }
	.sbg-empty { color: #6b7280; text-align: center; padding: 48px 16px; }
	.sbg-phone { width: 236px; height: 420px; border: 10px solid #1f2937; border-radius: 32px; position: relative; overflow: hidden; background: #e5e7eb; margin: 0 auto; }
	.sbg-phone-bg { position: absolute; top: 0; left: 0; right: 0; aspect-ratio: 3 / 2; overflow: hidden; background: #cbd5e1; }
	.sbg-phone-bg img { display: block; }
	.sbg-phone-bg.sbg-static img { width: 100%; height: 100%; object-fit: cover; }
	.sbg-phone-search { position: absolute; left: 12px; right: 12px; top: 92px; background: #fff; border-radius: 10px; padding: 8px 10px; font-size: 11px; color: #6b7280; box-shadow: 0 4px 14px rgba(0,0,0,.18); }
	.sbg-phone-content { position: absolute; left: 12px; right: 12px; top: 160px; }
	.sbg-phone-content div { background: #d1d5db; border-radius: 8px; height: 64px; margin-bottom: 10px; }
	.sbg-phone-label { text-align: center; font-size: 12px; color: #6b7280; margin-top: 8px; }
	.sbg-rules li { margin-bottom: 4px; }
</style>
<div class="page-wrapper compact-wrapper" id="pageWrapper">
	<?php require 'include/inside_top.php'; ?>
	<div class="page-body-wrapper">
		<?php require 'include/sidebar.php'; ?>
		<div class="page-body">
			<div class="container-fluid">
				<div class="page-title">
					<div class="row">
						<div class="col-12">
							<h3>Home Page: Search Tool Image</h3>
						</div>
					</div>
				</div>
			</div>
			<div class="container-fluid">
				<div class="row">
					<div class="col-xl-8">
						<div class="card">
							<div class="card-body">
								<h5 class="h5_set"><i class="fa fa-image"></i> Upload and position</h5>
								<ul class="sbg-rules text-muted small mb-3">
									<li>JPG, PNG or WEBP, up to 5MB.</li>
									<li>Recommended <?php echo SEARCH_BG_RECOMMENDED_WIDTH; ?> × <?php echo SEARCH_BG_RECOMMENDED_HEIGHT; ?> pixels (3:2). Minimum <?php echo SEARCH_BG_MIN_WIDTH; ?> × <?php echo SEARCH_BG_MIN_HEIGHT; ?> pixels.</li>
									<li>Drag and zoom the image so the 3:2 frame shows what should appear behind the search tool. Larger images are scaled down to <?php echo SEARCH_BG_RECOMMENDED_WIDTH; ?> × <?php echo SEARCH_BG_RECOMMENDED_HEIGHT; ?>.</li>
								</ul>
								<?php if ($serverLimit < SEARCH_BG_MAX_BYTES) { ?>
									<div class="alert alert-warning small">This server currently accepts uploads up to <?php echo htmlspecialchars(searchBackgroundFormatBytes($serverLimit)); ?>. Larger images will be refused until the server admin raises the PHP upload limit to at least 6MB.</div>
								<?php } ?>
								<div class="mb-3">
									<input type="file" id="sbg-file" class="form-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
								</div>
								<div id="sbg-alert" class="alert d-none" role="alert"></div>
								<div class="sbg-stage mb-3">
									<div id="sbg-empty" class="sbg-empty">Choose an image to start.</div>
									<img id="sbg-crop" alt="" class="d-none">
								</div>
								<div class="d-flex gap-2 flex-wrap">
									<button type="button" id="sbg-reset" class="btn btn-light" disabled>Reset position</button>
									<button type="button" id="sbg-cancel" class="btn btn-light" disabled>Cancel</button>
									<button type="button" id="sbg-publish" class="btn btn-primary" disabled>Save and publish</button>
								</div>
							</div>
						</div>
					</div>
					<div class="col-xl-4">
						<div class="card">
							<div class="card-body">
								<h5 class="h5_set"><i class="fa fa-mobile"></i> Preview</h5>
								<div class="sbg-phone">
									<div id="sbg-preview" class="sbg-phone-bg sbg-static">
										<?php if ($currentImage !== '') { ?>
											<img id="sbg-current" src="<?php echo htmlspecialchars($currentImage); ?>" alt="Current search background">
										<?php } ?>
									</div>
									<div class="sbg-phone-search"><i class="fa fa-search"></i> Search properties</div>
									<div class="sbg-phone-content"><div></div><div></div><div></div></div>
								</div>
								<div id="sbg-preview-label" class="sbg-phone-label">
									<?php if ($currentImage !== '') { ?>
										Live now<?php echo $currentUpdated !== '' ? ', published ' . htmlspecialchars(date('j M Y, H:i', strtotime($currentUpdated))) : ''; ?>
									<?php } else { ?>
										No custom image yet. The app shows its built-in background.
									<?php } ?>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
<?php require 'include/footer.php'; ?>
<script src="assets/js/image-cropper/cropper.js"></script>
<script>
	$(function() {
		var MAX_BYTES = <?php echo SEARCH_BG_MAX_BYTES; ?>;
		var SERVER_LIMIT = <?php echo (int) min($serverLimit, PHP_INT_MAX); ?>;
		var MIN_W = <?php echo SEARCH_BG_MIN_WIDTH; ?>;
		var MIN_H = <?php echo SEARCH_BG_MIN_HEIGHT; ?>;
		var REC_W = <?php echo SEARCH_BG_RECOMMENDED_WIDTH; ?>;
		var REC_H = <?php echo SEARCH_BG_RECOMMENDED_HEIGHT; ?>;
		var GENERIC = <?php echo json_encode(SEARCH_BG_GENERIC_ERROR); ?>;
		var TYPES = ['image/jpeg', 'image/png', 'image/webp'];
		var $file = $('#sbg-file'), $img = $('#sbg-crop'), $alert = $('#sbg-alert');
		var $preview = $('#sbg-preview'), $label = $('#sbg-preview-label');
		var currentHtml = $preview.html(), currentLabel = $label.html();
		var selected = null, objectUrl = null, cropOk = false;

		function showAlert(kind, text) {
			$alert.removeClass('d-none alert-danger alert-success alert-warning alert-info').addClass('alert-' + kind).text(text);
		}
		function hideAlert() { $alert.addClass('d-none').text(''); }
		function setButtons(enabled) {
			$('#sbg-reset, #sbg-cancel').prop('disabled', !enabled);
			$('#sbg-publish').prop('disabled', !(enabled && cropOk));
		}
		function clearSelection() {
			if ($img.data('cropper')) { $img.cropper('destroy'); }
			if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
			selected = null; cropOk = false;
			$img.addClass('d-none').attr('src', '');
			$('#sbg-empty').removeClass('d-none');
			$preview.addClass('sbg-static').html(currentHtml);
			$label.html(currentLabel);
			$file.val('');
			setButtons(false);
		}
		function startCropper() {
			$('#sbg-empty').addClass('d-none');
			$img.removeClass('d-none');
			$preview.removeClass('sbg-static').empty();
			$label.text('Preview, not published yet');
			$img.cropper({
				aspectRatio: REC_W / REC_H,
				viewMode: 1,
				dragMode: 'move',
				autoCropArea: 1,
				checkOrientation: false,
				cropBoxMovable: true,
				cropBoxResizable: true,
				toggleDragModeOnDblclick: false,
				preview: '#sbg-preview',
				crop: function(e) {
					var box = (e && e.detail) || (e && e.originalEvent && e.originalEvent.detail) || e || {};
					var w = Math.round(box.width), h = Math.round(box.height);
					cropOk = w >= MIN_W && h >= MIN_H;
					if (!cropOk) {
						showAlert('warning', 'The selected area is ' + w + ' × ' + h + ' pixels. Zoom out so it covers at least ' + MIN_W + ' × ' + MIN_H + ' pixels.');
					} else if (w < REC_W) {
						showAlert('info', 'The selected area is ' + w + ' × ' + h + ' pixels, so it will be published at that size. ' + REC_W + ' × ' + REC_H + ' is recommended for the sharpest result.');
					} else if ($alert.hasClass('alert-warning') || $alert.hasClass('alert-info')) {
						hideAlert();
					}
					setButtons(true);
				}
			});
		}

		$file.on('change', function() {
			hideAlert();
			var file = this.files && this.files[0];
			if ($img.data('cropper')) { $img.cropper('destroy'); }
			if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
			selected = null; cropOk = false; setButtons(false);
			if (!file) { clearSelection(); return; }
			var ext = (file.name.split('.').pop() || '').toLowerCase();
			if (TYPES.indexOf(file.type) === -1 || ['jpg', 'jpeg', 'png', 'webp'].indexOf(ext) === -1) {
				clearSelection();
				showAlert('danger', 'Unsupported format. Upload a JPG, PNG or WEBP image.');
				return;
			}
			if (file.size > MAX_BYTES) {
				clearSelection();
				showAlert('danger', 'The image is larger than 5MB. Choose a smaller file.');
				return;
			}
			if (file.size > SERVER_LIMIT) {
				clearSelection();
				showAlert('danger', 'The image is larger than this server accepts. Ask the server admin to raise the upload limit to at least 6MB.');
				return;
			}
			objectUrl = URL.createObjectURL(file);
			var probe = new Image();
			probe.onload = function() {
				if (probe.naturalWidth < MIN_W || probe.naturalHeight < MIN_H) {
					clearSelection();
					showAlert('danger', 'The image is ' + probe.naturalWidth + ' × ' + probe.naturalHeight + ' pixels. It must be at least ' + MIN_W + ' × ' + MIN_H + ' pixels.');
					return;
				}
				selected = file;
				$img.one('load', startCropper).attr('src', objectUrl);
			};
			probe.onerror = function() {
				clearSelection();
				showAlert('danger', 'This file could not be read as an image. Upload a JPG, PNG or WEBP image.');
			};
			probe.src = objectUrl;
		});

		$('#sbg-reset').on('click', function() { if ($img.data('cropper')) { $img.cropper('reset'); } });
		$('#sbg-cancel').on('click', function() { hideAlert(); clearSelection(); });

		$('#sbg-publish').on('click', function() {
			if (!selected || !$img.data('cropper') || !cropOk) { return; }
			var data = $img.cropper('getData', true);
			var body = new FormData();
			body.append('type', 'save_search_bg');
			body.append('image', selected);
			body.append('crop_x', data.x);
			body.append('crop_y', data.y);
			body.append('crop_width', data.width);
			body.append('crop_height', data.height);
			var $btn = $(this).prop('disabled', true).text('Publishing...');
			fetch('include/property.php', { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function(res) {
					if (res.status === 413) {
						return { title: 'The image is larger than this server accepts. Ask the server admin to raise the upload limit to at least 6MB.' };
					}
					return res.json().catch(function() { return {}; });
				})
				.then(function(json) {
					if (json.Result === 'true' && json.image) {
						currentHtml = '<img id="sbg-current" src="' + $('<div>').text(json.image).html() + '" alt="Current search background">';
						currentLabel = 'Live now, published just now';
						clearSelection();
						showAlert('success', (json.title || 'Search background published.') + ' The app will show it the next time Home loads.');
					} else if (json.action === 'index.php') {
						window.location.href = 'index.php';
					} else {
						showAlert('danger', json.title || GENERIC);
					}
				})
				.catch(function() { showAlert('danger', GENERIC); })
				.finally(function() { $btn.text('Save and publish'); setButtons(!!selected); });
		});
	});
</script>
</body>
</html>
