<?php
/**
 * Dashboard View
 *
 * @package DragonCronManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are not truly global.

// Provided by Admin::render_dashboard_page(): tab, events, health, summary, schedules, logs, log_stats, trashed_events, trash_count.
$dragoncronmanager_tabs            = array(
	'events'    => __( 'Cron Events', 'dragon-cron-manager' ),
	'trash'     => __( 'Trash', 'dragon-cron-manager' ),
	'logs'      => __( 'Run Log', 'dragon-cron-manager' ),
	'schedules' => __( 'Schedules', 'dragon-cron-manager' ),
);
$dragoncronmanager_datetime_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$dragoncronmanager_status_labels   = array(
	'running'   => __( 'Running', 'dragon-cron-manager' ),
	'completed' => __( 'Completed', 'dragon-cron-manager' ),
	'error'     => __( 'Error', 'dragon-cron-manager' ),
);
?>
<div class="wrap dragon-ui dcm-dashboard">
	<h1 class="dragon-title wp-heading-inline"><span class="dragon-mark" aria-hidden="true"></span>
		<?php esc_html_e( 'Dragon Cron Manager', 'dragon-cron-manager' ); ?>
	</h1>

	<!-- Health Status -->
	<?php if ( ! empty( $health['issues'] ) || ! empty( $health['info'] ) ) : ?>
		<div class="dcm-health-bar dcm-health-<?php echo esc_attr( $health['status'] ); ?>">
			<?php foreach ( $health['issues'] as $dragoncronmanager_issue ) : ?>
				<span class="dcm-health-item dcm-health-<?php echo esc_attr( $dragoncronmanager_issue['type'] ); ?>">
					<span class="dashicons dashicons-<?php echo 'warning' === $dragoncronmanager_issue['type'] ? 'warning' : 'info'; ?>"></span>
					<strong>
					<?php
					/* translators: %s: health check name */
					echo esc_html( sprintf( __( '%s:', 'dragon-cron-manager' ), $dragoncronmanager_issue['label'] ) );
					?>
					</strong>
					<?php echo esc_html( $dragoncronmanager_issue['message'] ); ?>
				</span>
			<?php endforeach; ?>
			<?php foreach ( $health['info'] as $dragoncronmanager_info ) : ?>
				<?php if ( isset( $dragoncronmanager_info['message'] ) ) : ?>
					<span class="dcm-health-item dcm-health-info">
						<span class="dashicons dashicons-info"></span>
						<strong>
					<?php
					/* translators: %s: health check name */
					echo esc_html( sprintf( __( '%s:', 'dragon-cron-manager' ), $dragoncronmanager_info['label'] ) );
					?>
					</strong>
						<?php echo esc_html( $dragoncronmanager_info['message'] ); ?>
					</span>
				<?php endif; ?>
			<?php endforeach; ?>
			<span class="dcm-health-item">
				<button type="button" class="button button-secondary dcm-diagnose-btn"><?php esc_html_e( 'Diagnose', 'dragon-cron-manager' ); ?></button>
			</span>
		</div>
	<?php endif; ?>

	<!-- Cron doctor results (filled by the Diagnose button) -->
	<div class="dcm-doctor-results" hidden>
		<h2><?php esc_html_e( 'Diagnosis', 'dragon-cron-manager' ); ?></h2>
		<p class="dcm-doctor-last-activity"></p>
		<div class="dcm-doctor-findings"></div>
	</div>

	<!-- Stats Cards -->
	<div class="dcm-stats-grid">
		<div class="dcm-stat-card">
			<div class="dcm-stat-number"><?php echo esc_html( number_format_i18n( $summary['total'] ) ); ?></div>
			<div class="dcm-stat-label"><?php esc_html_e( 'Total Events', 'dragon-cron-manager' ); ?></div>
		</div>
		<div class="dcm-stat-card">
			<div class="dcm-stat-number"><?php echo esc_html( number_format_i18n( $summary['recurring'] ) ); ?></div>
			<div class="dcm-stat-label"><?php esc_html_e( 'Recurring', 'dragon-cron-manager' ); ?></div>
		</div>
		<div class="dcm-stat-card <?php echo $summary['overdue'] > 0 ? 'dcm-warning' : ''; ?>">
			<div class="dcm-stat-number"><?php echo esc_html( number_format_i18n( $summary['overdue'] ) ); ?></div>
			<div class="dcm-stat-label"><?php esc_html_e( 'Overdue', 'dragon-cron-manager' ); ?></div>
		</div>
		<div class="dcm-stat-card">
			<div class="dcm-stat-number"><?php echo esc_html( number_format_i18n( $log_stats['today'] ) ); ?></div>
			<div class="dcm-stat-label"><?php esc_html_e( 'Runs Today', 'dragon-cron-manager' ); ?></div>
		</div>
	</div>

	<!-- Tabs -->
	<nav class="nav-tab-wrapper">
		<?php foreach ( $dragoncronmanager_tabs as $dragoncronmanager_tab_key => $dragoncronmanager_tab_label ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'tab', $dragoncronmanager_tab_key ) ); ?>"
				class="nav-tab <?php echo $tab === $dragoncronmanager_tab_key ? 'nav-tab-active' : ''; ?>">
				<?php echo esc_html( $dragoncronmanager_tab_label ); ?>
				<?php if ( 'trash' === $dragoncronmanager_tab_key && $trash_count > 0 ) : ?>
					<span class="dcm-trash-count"><?php echo esc_html( number_format_i18n( $trash_count ) ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<!-- Tab Content -->
	<div class="dcm-tab-content">
		<?php if ( 'events' === $tab ) : ?>
			<!-- Add Event -->
			<div class="dcm-add-event">
				<button type="button" class="button" id="dcm-add-event-toggle" aria-expanded="false">
					<?php esc_html_e( 'Add Event', 'dragon-cron-manager' ); ?>
				</button>
				<div class="dcm-add-event-form" id="dcm-add-event-form" hidden>
					<p>
						<label for="dcm-ae-hook"><strong><?php esc_html_e( 'Hook name', 'dragon-cron-manager' ); ?></strong></label><br>
						<input type="text" id="dcm-ae-hook" class="regular-text" placeholder="my_custom_hook" autocomplete="off">
					</p>
					<p>
						<label for="dcm-ae-schedule"><strong><?php esc_html_e( 'Schedule', 'dragon-cron-manager' ); ?></strong></label><br>
						<select id="dcm-ae-schedule">
							<option value=""><?php esc_html_e( 'Once (single event)', 'dragon-cron-manager' ); ?></option>
							<?php foreach ( $schedules as $dragoncronmanager_sched_key => $dragoncronmanager_sched ) : ?>
								<option value="<?php echo esc_attr( $dragoncronmanager_sched_key ); ?>">
									<?php echo esc_html( $dragoncronmanager_sched['display'] ?? $dragoncronmanager_sched_key ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label for="dcm-ae-time"><strong><?php esc_html_e( 'First run', 'dragon-cron-manager' ); ?></strong></label><br>
						<input type="datetime-local" id="dcm-ae-time">
						<span class="description">
							<?php
							printf(
								/* translators: %s: the site's timezone, e.g. "Europe/London" or "UTC+2" */
								esc_html__( 'Site time (%s). Leave blank to run as soon as possible.', 'dragon-cron-manager' ),
								esc_html( wp_timezone_string() )
							);
							?>
						</span>
					</p>
					<p>
						<label for="dcm-ae-args"><strong><?php esc_html_e( 'Arguments (JSON array, optional)', 'dragon-cron-manager' ); ?></strong></label><br>
						<input type="text" id="dcm-ae-args" class="regular-text" placeholder="[]" autocomplete="off">
					</p>
					<p>
						<button type="button" class="button button-primary" id="dcm-ae-submit"><?php esc_html_e( 'Schedule Event', 'dragon-cron-manager' ); ?></button>
					</p>
				</div>
			</div>

			<!-- Events Table -->
			<table class="wp-list-table widefat fixed striped dcm-events-table">
				<thead>
					<tr>
						<th class="dcm-col-hook" scope="col"><?php esc_html_e( 'Hook', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-schedule" scope="col"><?php esc_html_e( 'Schedule', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-next" scope="col"><?php esc_html_e( 'Next Run', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-args" scope="col"><?php esc_html_e( 'Args', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-actions" scope="col"><?php esc_html_e( 'Actions', 'dragon-cron-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $events ) ) : ?>
						<tr>
							<td colspan="5"><?php esc_html_e( 'No cron events found.', 'dragon-cron-manager' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $events as $dragoncronmanager_event ) : ?>
							<tr class="<?php echo $dragoncronmanager_event['is_overdue'] ? 'dcm-overdue' : ''; ?>"
								data-hook="<?php echo esc_attr( $dragoncronmanager_event['hook'] ); ?>"
								data-key="<?php echo esc_attr( $dragoncronmanager_event['key'] ); ?>"
								data-timestamp="<?php echo esc_attr( $dragoncronmanager_event['timestamp'] ); ?>"
								data-args="<?php echo esc_attr( wp_json_encode( $dragoncronmanager_event['args'] ) ); ?>">
								<td class="dcm-col-hook">
									<strong><?php echo esc_html( $dragoncronmanager_event['hook'] ); ?></strong>
									<?php if ( $dragoncronmanager_event['is_core'] ) : ?>
										<span class="dcm-badge dcm-badge-core" title="<?php esc_attr_e( 'WordPress Core', 'dragon-cron-manager' ); ?>"><?php echo esc_html_x( 'core', 'badge for a WordPress core cron event', 'dragon-cron-manager' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="dcm-col-schedule">
									<?php if ( $dragoncronmanager_event['is_recurring'] ) : ?>
										<span class="dcm-schedule"><?php echo esc_html( $schedules[ $dragoncronmanager_event['schedule'] ]['display'] ?? $dragoncronmanager_event['schedule'] ); ?></span>
										<br><small><?php echo esc_html( human_time_diff( 0, $dragoncronmanager_event['interval'] ) ); ?></small>
									<?php else : ?>
										<span class="dcm-schedule dcm-single"><?php esc_html_e( 'Single', 'dragon-cron-manager' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="dcm-col-next">
									<?php if ( $dragoncronmanager_event['is_overdue'] ) : ?>
										<span class="dcm-overdue-badge"><?php echo esc_html( $dragoncronmanager_event['next_run'] ); ?></span>
									<?php else : ?>
										<?php echo esc_html( $dragoncronmanager_event['next_run'] ); ?>
									<?php endif; ?>
									<br><small><?php echo esc_html( wp_date( $dragoncronmanager_datetime_format, $dragoncronmanager_event['timestamp'] ) ); ?></small>
								</td>
								<td class="dcm-col-args">
									<?php if ( ! empty( $dragoncronmanager_event['args'] ) ) : ?>
										<code class="dcm-args"><?php echo esc_html( wp_json_encode( $dragoncronmanager_event['args'] ) ); ?></code>
									<?php else : ?>
										<span class="dcm-no-args">-</span>
									<?php endif; ?>
								</td>
								<td class="dcm-col-actions">
									<button type="button" class="button button-small dcm-run-event" title="<?php esc_attr_e( 'Execute now and reschedule next run', 'dragon-cron-manager' ); ?>">
										<span class="dashicons dashicons-controls-play"></span>
										<?php esc_html_e( 'Run', 'dragon-cron-manager' ); ?>
									</button>
									<button type="button" class="button button-small dcm-test-event" title="<?php esc_attr_e( 'Execute now without changing schedule', 'dragon-cron-manager' ); ?>">
										<span class="dashicons dashicons-visibility"></span>
										<?php esc_html_e( 'Test', 'dragon-cron-manager' ); ?>
									</button>
									<?php if ( ! $dragoncronmanager_event['is_core'] ) : ?>
										<button type="button" class="button button-small dcm-trash-event" title="<?php esc_attr_e( 'Move to trash (recoverable for 30 days)', 'dragon-cron-manager' ); ?>">
											<span class="dashicons dashicons-trash"></span>
											<?php esc_html_e( 'Trash', 'dragon-cron-manager' ); ?>
										</button>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

		<?php elseif ( 'trash' === $tab ) : ?>
			<!-- Trash Table -->
			<div class="dcm-trash-header">
				<p class="dcm-trash-info">
					<?php esc_html_e( 'Trashed cron events are automatically deleted after 30 days.', 'dragon-cron-manager' ); ?>
				</p>
				<?php if ( $trash_count > 0 ) : ?>
					<button type="button" id="dcm-empty-trash" class="button">
						<?php esc_html_e( 'Empty Trash', 'dragon-cron-manager' ); ?>
					</button>
				<?php endif; ?>
			</div>

			<table class="wp-list-table widefat fixed striped dcm-trash-table">
				<thead>
					<tr>
						<th class="dcm-col-hook" scope="col"><?php esc_html_e( 'Hook', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-schedule" scope="col"><?php esc_html_e( 'Schedule', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-trashed" scope="col"><?php esc_html_e( 'Trashed', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-expires" scope="col"><?php esc_html_e( 'Auto-Delete', 'dragon-cron-manager' ); ?></th>
						<th class="dcm-col-actions" scope="col"><?php esc_html_e( 'Actions', 'dragon-cron-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $trashed_events ) ) : ?>
						<tr>
							<td colspan="5"><?php esc_html_e( 'No trashed cron events.', 'dragon-cron-manager' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $trashed_events as $dragoncronmanager_trashed ) : ?>
							<tr data-trash-id="<?php echo esc_attr( $dragoncronmanager_trashed['trash_id'] ); ?>">
								<td class="dcm-col-hook">
									<strong><?php echo esc_html( $dragoncronmanager_trashed['hook'] ); ?></strong>
								</td>
								<td class="dcm-col-schedule">
									<?php if ( $dragoncronmanager_trashed['schedule'] ) : ?>
										<span class="dcm-schedule"><?php echo esc_html( $schedules[ $dragoncronmanager_trashed['schedule'] ]['display'] ?? $dragoncronmanager_trashed['schedule'] ); ?></span>
										<br><small><?php echo esc_html( human_time_diff( 0, $dragoncronmanager_trashed['interval'] ) ); ?></small>
									<?php else : ?>
										<span class="dcm-schedule dcm-single"><?php esc_html_e( 'Single', 'dragon-cron-manager' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="dcm-col-trashed">
									<?php
									printf(
										/* translators: %s: human-readable time difference */
										esc_html__( '%s ago', 'dragon-cron-manager' ),
										esc_html( human_time_diff( $dragoncronmanager_trashed['trashed_at'] ) )
									);
									?>
									<br><small><?php echo esc_html( wp_date( $dragoncronmanager_datetime_format, $dragoncronmanager_trashed['trashed_at'] ) ); ?></small>
								</td>
								<td class="dcm-col-expires">
									<?php if ( $dragoncronmanager_trashed['is_expired'] ) : ?>
										<span class="dcm-expired-badge"><?php esc_html_e( 'Expired', 'dragon-cron-manager' ); ?></span>
									<?php else : ?>
										<?php
										printf(
											/* translators: %s: number of days */
											esc_html( _n( '%s day', '%s days', (int) $dragoncronmanager_trashed['days_left'], 'dragon-cron-manager' ) ),
											esc_html( number_format_i18n( $dragoncronmanager_trashed['days_left'] ) )
										);
										?>
									<?php endif; ?>
								</td>
								<td class="dcm-col-actions">
									<button type="button" class="button button-small dcm-restore-event" title="<?php esc_attr_e( 'Restore this cron event to active schedule', 'dragon-cron-manager' ); ?>">
										<span class="dashicons dashicons-undo"></span>
										<?php esc_html_e( 'Restore', 'dragon-cron-manager' ); ?>
									</button>
									<button type="button" class="button button-small dcm-delete-event" title="<?php esc_attr_e( 'Permanently delete - cannot be undone', 'dragon-cron-manager' ); ?>">
										<span class="dashicons dashicons-dismiss"></span>
										<?php esc_html_e( 'Delete', 'dragon-cron-manager' ); ?>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

		<?php elseif ( 'logs' === $tab ) : ?>
			<!-- Logs Table -->
			<p class="description">
				<?php esc_html_e( 'Records automatic WP-Cron ticks as they run, plus runs started from this screen (the Run and Test buttons). The Source column shows which is which.', 'dragon-cron-manager' ); ?>
			</p>
			<div class="dcm-logs-header">
				<div class="dcm-log-stats">
					<?php /* translators: %s: total number of log entries */ ?>
					<span><?php printf( esc_html__( 'Total: %s', 'dragon-cron-manager' ), esc_html( number_format_i18n( $log_stats['total'] ) ) ); ?></span>
					<?php /* translators: %1$s: error count, %2$s: error rate percentage */ ?>
					<span><?php printf( esc_html__( 'Errors: %1$s (%2$s%%)', 'dragon-cron-manager' ), esc_html( number_format_i18n( $log_stats['errors'] ) ), esc_html( number_format_i18n( $log_stats['error_rate'], 1 ) ) ); ?></span>
					<?php /* translators: %s: average duration in seconds */ ?>
					<span><?php printf( esc_html__( 'Avg Duration: %ss', 'dragon-cron-manager' ), esc_html( number_format_i18n( $log_stats['avg_duration'], 3 ) ) ); ?></span>
				</div>
				<button type="button" id="dcm-clear-logs" class="button">
					<?php esc_html_e( 'Clear Logs', 'dragon-cron-manager' ); ?>
				</button>
			</div>

			<table class="wp-list-table widefat fixed striped dcm-logs-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Hook', 'dragon-cron-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Source', 'dragon-cron-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Start Time', 'dragon-cron-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Duration', 'dragon-cron-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'dragon-cron-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr>
							<td colspan="5"><?php esc_html_e( 'No log entries yet.', 'dragon-cron-manager' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $logs as $dragoncronmanager_log ) : ?>
							<?php $dragoncronmanager_source = ( isset( $dragoncronmanager_log['source'] ) && 'auto' === $dragoncronmanager_log['source'] ) ? 'auto' : 'manual'; ?>
							<tr class="dcm-log-<?php echo esc_attr( $dragoncronmanager_log['status'] ); ?>">
								<td><code><?php echo esc_html( $dragoncronmanager_log['hook'] ); ?></code></td>
								<td>
									<span class="dcm-source dcm-source-<?php echo esc_attr( $dragoncronmanager_source ); ?>">
										<?php echo 'auto' === $dragoncronmanager_source ? esc_html__( 'Automatic', 'dragon-cron-manager' ) : esc_html__( 'Manual', 'dragon-cron-manager' ); ?>
									</span>
								</td>
								<td><?php echo esc_html( wp_date( $dragoncronmanager_datetime_format, (int) strtotime( get_gmt_from_date( $dragoncronmanager_log['start_time'] ) . ' UTC' ) ) ); ?></td>
								<td>
									<?php if ( $dragoncronmanager_log['duration'] ) : ?>
										<?php
										printf(
											/* translators: %s: duration in seconds */
											esc_html__( '%ss', 'dragon-cron-manager' ),
											esc_html( number_format_i18n( $dragoncronmanager_log['duration'], 3 ) )
										);
										?>
									<?php else : ?>
										-
									<?php endif; ?>
								</td>
								<td>
									<span class="dcm-status dcm-status-<?php echo esc_attr( $dragoncronmanager_log['status'] ); ?>">
										<?php echo esc_html( $dragoncronmanager_status_labels[ $dragoncronmanager_log['status'] ] ?? $dragoncronmanager_log['status'] ); ?>
									</span>
									<?php if ( ! empty( $dragoncronmanager_log['error_message'] ) ) : ?>
										<br><small class="dcm-error-msg"><?php echo esc_html( $dragoncronmanager_log['error_message'] ); ?></small>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

		<?php elseif ( 'schedules' === $tab ) : ?>
			<!-- Schedules Table -->
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'dragon-cron-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Interval', 'dragon-cron-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Display', 'dragon-cron-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $schedules as $dragoncronmanager_name => $dragoncronmanager_schedule ) : ?>
						<tr>
							<td><code><?php echo esc_html( $dragoncronmanager_name ); ?></code></td>
							<td>
								<?php
								printf(
									/* translators: %s: number of seconds */
									esc_html( _n( '%s second', '%s seconds', (int) $dragoncronmanager_schedule['interval'], 'dragon-cron-manager' ) ),
									esc_html( number_format_i18n( $dragoncronmanager_schedule['interval'] ) )
								);
								?>
								<br><small>(<?php echo esc_html( human_time_diff( 0, $dragoncronmanager_schedule['interval'] ) ); ?>)</small>
							</td>
							<td><?php echo esc_html( $dragoncronmanager_schedule['display'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<p class="dcm-family-note description">
		<?php esc_html_e( 'Part of the Dragon Core plugin family.', 'dragon-cron-manager' ); ?>
		<a href="https://dragoncore.ltd/plugins" target="_blank" rel="noopener"><?php esc_html_e( 'See all plugins', 'dragon-cron-manager' ); ?></a>
	</p>
</div>
