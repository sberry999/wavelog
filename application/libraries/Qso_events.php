<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Qso_events
 *
 * Lets an add-on react to a QSO being added, changed or deleted without
 * editing Logbook_model. Every model listed in config/qso_events.php that has
 * a method on_<event> is called:
 *
 *     qso_after_insert  ($qso_id, $data, $skipexport)  after a single QSO is saved
 *     qso_after_update  ($qso_id)                      after a QSO is edited
 *     qso_before_delete ($row)                         before a QSO is deleted
 *
 * A listener may return messages as [['provider' => ..., 'message' => ...]].
 * Errors are logged and swallowed, an add-on must never stop a QSO from
 * being saved or deleted.
 */
class Qso_events {

	private $CI;
	private ?array $listeners = null;

	public function __construct() {
		$this->CI =& get_instance();
	}

	/**
	 * Call every listener that handles the event
	 *
	 * @param string $event   Event name, e.g. 'qso_after_insert'
	 * @param mixed  ...$args Passed to each listener unchanged
	 * @return array Messages returned by the listeners
	 */
	public function fire($event, ...$args) {
		$messages = [];
		$method = 'on_' . $event;
		foreach ($this->get_listeners() as $model) {
			try {
				$this->CI->load->is_loaded($model) ?: $this->CI->load->model($model);
				$name = strtolower(basename($model));
				if (!method_exists($this->CI->$name, $method)) {
					continue;
				}
				foreach ((array) $this->CI->$name->$method(...$args) as $msg) {
					if (is_array($msg) && isset($msg['message'])) {
						$messages[] = ['provider' => $msg['provider'] ?? $name, 'message' => $msg['message']];
					}
				}
			} catch (Throwable $e) {
				log_message('error', 'QSO event ' . $event . ' failed in ' . $model . ': ' . $e->getMessage());
			}
		}
		return $messages;
	}

	private function get_listeners() {
		if ($this->listeners === null) {
			$this->CI->config->load('qso_events', TRUE, TRUE);
			$this->listeners = (array) ($this->CI->config->item('listeners', 'qso_events') ?: []);
		}
		return $this->listeners;
	}
}
