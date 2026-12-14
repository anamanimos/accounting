<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Whatsapp extends CI_Controller {

    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('username')) {
            redirect('login');
        }
        $this->load->model('app_model');
        if (!class_exists('Env') && file_exists(FCPATH . 'application/config/env.php')) {
            require_once FCPATH . 'application/config/env.php';
        }
    }

    public function index()
    {
        $status = 'unknown';
        $qrData = null;
        $jid = null;

        $gateway_url = rtrim($this->app_model->get_setting('wa_gateway_url', ''), '/');
        if (empty($gateway_url)) {
            $gateway_url = class_exists('Env') ? (Env::get('WA_GATEWAY_URL') ?: 'https://wag.nams.my.id') : 'https://wag.nams.my.id';
        }

        $username = $this->app_model->get_setting('wa_gateway_username', '');
        if (empty($username)) {
            $username = class_exists('Env') ? (Env::get('WA_GATEWAY_USERNAME') ?: 'admin') : 'admin';
        }

        $password = $this->app_model->get_setting('wa_gateway_password', '');
        if (empty($password)) {
            $password = class_exists('Env') ? (Env::get('WA_GATEWAY_PASSWORD') ?: 'admin') : 'admin';
        }

        $device_id = $this->app_model->get_setting('wa_device_id', '');
        if (empty($device_id)) {
            $device_id = class_exists('Env') ? (Env::get('WA_DEVICE_ID') ?: 'erp-damaijaya') : 'erp-damaijaya';
        }

        $group_id = $this->app_model->get_setting('wa_group_id', '');
        if (empty($group_id)) {
            $group_id = class_exists('Env') ? (Env::get('WA_GROUP_ID') ?: '120363426581172416@g.us') : '120363426581172416@g.us';
        }

        $api_version = $this->app_model->get_setting('wa_api_version', '');
        if (empty($api_version)) {
            $api_version = class_exists('Env') ? (Env::get('GOWA_API_VERSION') ?: 'v10') : 'v10';
        }
        $is_v10 = strtolower($api_version) !== 'v9';

        // Check status (Dual-Mode v9 & v10)
        $status_path = $is_v10 ? '/devices/' . rawurlencode($device_id) . '/status' : '/app/status';
        $statusData = $this->_curl_get($gateway_url . $status_path, $username, $password, $device_id);

        if ($statusData && isset($statusData['results'])) {
            if (!empty($statusData['results']['is_connected']) && !empty($statusData['results']['is_logged_in'])) {
                $status = 'connected';
                $jid = $statusData['results']['jid'] ?? null;
            } else {
                $status = 'disconnected';
            }
        } else {
            $status = 'error';
        }

        // If disconnected, try to get QR code (Dual-Mode v9 & v10)
        if ($status === 'disconnected') {
            $login_path = $is_v10 ? '/devices/' . rawurlencode($device_id) . '/login' : '/app/login';
            $loginData = $this->_curl_get($gateway_url . $login_path, $username, $password, $device_id);
            if ($loginData && isset($loginData['results'])) {
                $qrData = $loginData['results'];
                if (!empty($qrData['qr_link']) && strpos($qrData['qr_link'], 'http://') === 0) {
                    $qrData['qr_link'] = preg_replace('#^https?://[^/]+#', $gateway_url, $qrData['qr_link']);
                }
            }
        }

        $d = [
            'status' => $status,
            'qrData' => $qrData,
            'jid' => $jid,
            'gateway_url' => $gateway_url,
            'api_version' => $api_version,
            'username' => $username,
            'password' => $password,
            'device_id' => $device_id,
            'group_id' => $group_id,
            'title' => 'Manajemen WhatsApp',
            'content' => 'whatsapp/index',
            'user' => (object) [
                'nama_lengkap' => $this->session->userdata('nama_lengkap'),
                'level'        => $this->session->userdata('level'),
                'email'        => $this->session->userdata('username') . '@accounting.test'
            ]
        ];

        $this->load->view('templates/main', $d);
    }

    public function simpan()
    {
        if (!$this->session->userdata('username')) {
            redirect('login');
        }

        $wa_gateway_url      = rtrim(trim($this->input->post('wa_gateway_url')), '/');
        $wa_api_version      = strtolower(trim($this->input->post('wa_api_version')));
        $wa_device_id        = trim($this->input->post('wa_device_id'));
        $wa_group_id         = trim($this->input->post('wa_group_id'));
        $wa_gateway_username = trim($this->input->post('wa_gateway_username'));
        $wa_gateway_password = trim($this->input->post('wa_gateway_password'));

        if (empty($wa_gateway_url)) {
            $wa_gateway_url = 'https://wag.nams.my.id';
        }
        if (!in_array($wa_api_version, ['v9', 'v10'], true)) {
            $wa_api_version = 'v10';
        }

        $this->app_model->set_setting('wa_gateway_url', $wa_gateway_url);
        $this->app_model->set_setting('wa_api_version', $wa_api_version);
        $this->app_model->set_setting('wa_device_id', $wa_device_id);
        $this->app_model->set_setting('wa_group_id', $wa_group_id);
        $this->app_model->set_setting('wa_gateway_username', $wa_gateway_username);
        $this->app_model->set_setting('wa_gateway_password', $wa_gateway_password);

        $this->session->set_flashdata('success', 'Pengaturan WA Gateway berhasil disimpan.');
        redirect('whatsapp');
    }

    private function _curl_get($url, $username, $password, $device_id)
    {
        $ch = curl_init($url);
        $headers = [
            'X-Device-Id: ' . $device_id,
            'Authorization: Basic ' . base64_encode($username . ':' . $password)
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code == 200 || $http_code == 201) {
            return json_decode($response, true);
        }
        
        return null;
    }

    public function test_send()
    {
        if (!$this->session->userdata('username')) {
            return $this->output->set_content_type('application/json')->set_status_header(401)->set_output(json_encode(['status' => 'unauthorized']));
        }

        $gateway_url = rtrim($this->app_model->get_setting('wa_gateway_url', 'https://wag.nams.my.id'), '/');
        $username    = $this->app_model->get_setting('wa_gateway_username', 'admin');
        $password    = $this->app_model->get_setting('wa_gateway_password', 'admin');
        $device_id   = $this->app_model->get_setting('wa_device_id', 'erp-damaijaya');
        $group_id    = $this->app_model->get_setting('wa_group_id', '120363426581172416@g.us');

        $payload = [
            'phone' => $group_id,
            'message' => "🤖 *Tes Pesan dari Sistem Accounting*\n\nKoneksi WA Gateway berhasil terhubung ke server.\nWaktu: " . date('d-m-Y H:i:s'),
            'isGroup' => true,
        ];

        $ch = curl_init($gateway_url . '/send/message');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'X-Device-Id: ' . $device_id,
            'Authorization: Basic ' . base64_encode($username . ':' . $password),
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err = curl_error($ch);
        curl_close($ch);

        $res_data = json_decode($response, true);

        return $this->output->set_content_type('application/json')->set_output(json_encode([
            'http_code' => $http_code,
            'curl_error' => $curl_err,
            'response' => $res_data,
            'group_id' => $group_id
        ]));
    }
}
