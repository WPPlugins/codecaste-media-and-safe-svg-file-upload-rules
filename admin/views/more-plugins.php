<?php
/**
 * "More Plugins" tab panel.
 *
 * @package GlobalUploadPolicyController\Admin
 */

defined( 'ABSPATH' ) || exit;

use GlobalUploadPolicyController\Admin\Suggested_Plugins;

/**
 * Variables passed from Admin::render_page.
 *
 * @var string $active_tab Active tab identifier.
 */
$gupc_active_tab = isset( $active_tab ) ? (string) $active_tab : 'general';
?>

<!-- PANEL 3: MORE PLUGINS -->
<section class="gupc-panel" id="p-plugins" role="tabpanel" aria-labelledby="t-plugins" <?php echo 'plugins' === $gupc_active_tab ? '' : 'hidden'; ?>>
	<?php Suggested_Plugins::render(); ?>
</section>
