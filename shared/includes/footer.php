<?php
/* MyFKLab - footer.php
   Closes whatever header.php opened. Always the last include on a page. */

$pageLayout = $pageLayout ?? 'app';
$pageJs     = (array) ($pageJs ?? []);
?>
<?php if ($pageLayout === 'auth'): ?>
  </section>
</main>
<?php else: ?>
    </main>
    <footer class="footer">
      MyFKLab &middot; Faculty of Computing, Universiti Malaysia Pahang Al-Sultan Abdullah
    </footer>
  </div>
</div>
<?php endif; ?>
<script src="../shared/js/layout.js"></script>
<?php foreach ($pageJs as $js): ?>
<script src="<?= e($js) ?>"></script>
<?php endforeach; ?>
</body>
</html>
