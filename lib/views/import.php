<?php defined('TS_ROOT') or exit(); // Variables: $csrf, $limit, $zip, $fetch, $dom 
?>
<?php $limit = (int) ($limit ?? 0); ?>
<?php $zip = (bool) ($zip ?? false); ?>
<?php $fetch = (bool) ($fetch ?? false); ?>
<?php $dom = (bool) ($dom ?? class_exists('DOMDocument')); ?>
<link rel="stylesheet" href="<?= e(ts_file_v('assets/admin/import.css')) ?>">
<main class="list import" id="import"
  data-endpoint="<?= e(ts_url('admin/import')) ?>" data-report="<?= e(ts_url('admin/import/report')) ?>"
  data-posts="<?= e(ts_url('admin')) ?>" data-csrf="<?= e($csrf ?? '') ?>" data-limit="<?= (int) $limit ?>"
  data-fetch="<?= $fetch ? '1' : '0' ?>" data-comments="<?= e((string) ts_cfg('comments', 'off')) ?>">
  <div class="list-head">
    <h1>Import</h1>
    <a class="btn" href="<?= e(ts_url('admin')) ?>"><i class="fas fa-arrow-left"></i> Back to posts</a>
  </div>

  <p id="imp-error" class="alert" role="alert" hidden></p>

  <section class="card-block" id="imp-pick">
    <h2>Bring in your posts from another blog</h2>
    <p class="muted">Choose the file you exported from your old blog. Nothing is added to this blog until you confirm on the next screen.</p>
    <?php if (!$dom): ?>
      <p class="alert">This server’s PHP is missing the XML extension, so WordPress, Blogger, RSS and Medium files cannot be read. Ghost and Markdown files still work. Ask your host to turn on “xml” and “dom”.</p>
    <?php endif; ?>
    <label class="field" for="imp-file">
      <span class="lbl">Export file</span>
      <input type="file" id="imp-file" accept=".xml,.atom,.rss,.json,.md,.markdown,.zip,.html">
      <small class="muted">The largest file this server accepts is <?= e(TSImport::mb($limit)) ?> MB.<?= $zip ? ' A big export is much smaller as a zip file, and zip files are fine.' : '' ?></small>
    </label>
    <div class="btn-row">
      <button type="button" class="btn primary" id="imp-read" disabled><i class="fas fa-file-import"></i> Read the file</button>
    </div>
    <progress id="imp-up" max="100" value="0" hidden></progress>

    <details class="imp-help">
      <summary>How do I get the file?</summary>
      <dl>
        <dt>WordPress</dt>
        <dd>Tools → Export → All content → Download Export File. You get an .xml file.</dd>
        <dt>Blogger</dt>
        <dd>Settings → Manage blog → Back up content → Download. You get an .xml file. A Google Takeout zip of your blog works too.</dd>
        <dt>Ghost</dt>
        <dd>Settings → Labs → Export your content. You get a .json file.</dd>
        <dt>Medium</dt>
        <dd>Settings → Security and apps → Download your information. Upload the zip file you receive.</dd>
        <dt>Jekyll, Hugo, Hexo</dt>
        <dd>Put your folder of Markdown files, with any pictures, in a zip file and upload that.</dd>
        <dt>RSS or Atom</dt>
        <dd>Save the feed as a file. Feeds usually hold only the latest posts, so use an export when the old blog has one.</dd>
      </dl>
    </details>
  </section>

  <section id="imp-review" hidden>
    <div class="card-block">
      <h2 id="imp-found"></h2>
      <p class="muted" id="imp-file-name"></p>
      <div class="a-cards imp-cards" id="imp-cards"></div>
      <ul class="imp-notes" id="imp-notes"></ul>
      <ul class="rows imp-sample" id="imp-sample"></ul>
    </div>

    <form class="card-block" id="imp-options" autocomplete="off">
      <h2>What should come over?</h2>
      <label class="check"><input type="checkbox" name="pages" checked> <span>Pages</span></label>
      <label class="check"><input type="checkbox" name="drafts" checked> <span>Drafts <small class="muted">Unfinished posts. They stay private until you publish them.</small></span></label>
      <label class="check" id="imp-opt-comments"><input type="checkbox" name="comments" checked> <span>Comments <small class="muted">Spam and pingbacks are left out. Comments that were waiting for approval wait here too.</small></span></label>
      <label class="check" id="imp-opt-images"><input type="checkbox" name="images" <?= $fetch ? ' checked' : ' disabled' ?>> <span>Download the pictures <small class="muted" id="imp-images-hint"><?= e($fetch ? 'Copies pictures from the old blog into this one, so they keep working after the old blog is gone. This takes longer.' : 'This server cannot download files from other sites, so pictures will keep pointing at the old blog.') ?></small></span></label>
      <label class="check"><input type="checkbox" name="links" checked> <span>Fix links between posts <small class="muted">Links from one imported post to another point at the new addresses.</small></span></label>
      <div class="grid2">
        <div class="field"><span class="lbl" id="lbl-dupes">If a post already exists at the same address</span>
          <div data-plugin-select class="manual"><select name="dupes">
              <option value="skip">Skip it</option>
              <option value="rename">Import it with a new address</option>
            </select></div>
        </div>
        <div class="field"><span class="lbl" id="lbl-status">Publishing</span>
          <div data-plugin-select class="manual"><select name="status">
              <option value="keep">Keep each post as it was</option>
              <option value="draft">Import everything as a draft, so I can check it first</option>
            </select></div>
        </div>
      </div>
      <div class="btn-row">
        <button type="submit" class="btn primary" id="imp-go"><i class="fas fa-download"></i> <span>Import</span></button>
        <button type="button" class="btn" id="imp-cancel">Cancel</button>
      </div>
      <p class="muted imp-safe">Your existing posts are never changed or deleted. Importing again is safe.</p>
    </form>
  </section>

  <section class="card-block" id="imp-run" hidden>
    <h2 id="imp-run-title">Importing…</h2>
    <p class="muted">Keep this page open until it finishes.</p>
    <progress id="imp-bar" max="100" value="0"></progress>
    <p id="imp-status" class="muted" role="status" aria-live="polite"></p>
    <ul class="imp-log" id="imp-log"></ul>
    <div class="btn-row"><button type="button" class="btn" id="imp-retry" hidden>Try again</button></div>
  </section>

  <section class="card-block" id="imp-done" hidden>
    <h2 id="imp-done-title"></h2>
    <div class="a-cards imp-cards" id="imp-results"></div>
    <ul class="imp-notes" id="imp-done-notes"></ul>
    <div class="btn-row">
      <a class="btn primary" id="imp-view" href="<?= e(ts_url('admin')) ?>">See your posts</a>
      <a class="btn" id="imp-report" href="#"><i class="fas fa-file-csv"></i> Download the report</a>
      <button type="button" class="btn" id="imp-again">Import another file</button>
    </div>
    <p class="muted">The report lists the old address and the new address of every post, which helps if you want to redirect old links.</p>
  </section>
</main>
<script src="<?= e(ts_file_v('assets/admin/settings-ui.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/import.js')) ?>"></script>