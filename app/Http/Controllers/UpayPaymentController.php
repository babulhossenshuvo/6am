<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use App\Traits\Processor;
use App\Models\PaymentRequest;

class UpayPaymentController extends Controller
{
    use Processor;

    private $config_values;
    private $base_url;
    private $merchant_id;
    private $merchant_key;
    private $merchant_name;
    private $merchant_code;
    private $merchant_mobile;
    private $merchant_city;
    private $merchant_category_code;
    private $token;
    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $config = $this->payment_config('upay', 'payment_config');
        if (!is_null($config) && $config->mode == 'live') {
            $this->config_values = json_decode($config->live_values);
            $this->base_url = 'https://pg.upaysystem.com/';
        } elseif (!is_null($config) && $config->mode == 'test') {
            $this->config_values = json_decode($config->test_values);
            $this->base_url = 'https://uat-pg.upay.systems/';
        }

        if ($config) {
            $this->merchant_id = $this->config_values->merchant_id;
            $this->merchant_key = $this->config_values->merchant_key;
            $this->merchant_name = $this->config_values->merchant_name ?? 'Merchant';
            $this->merchant_code = $this->config_values->merchant_code ?? 'MERCHANT';
            $this->merchant_mobile = $this->config_values->merchant_mobile ?? '01700000000';
            $this->merchant_city = $this->config_values->merchant_city ?? 'Dhaka';
            $this->merchant_category_code = $this->config_values->merchant_category_code ?? '1234';
        }

        $this->payment = $payment;
        $this->user = $user;
    }

    /**
     * Get authentication token from Upay
     */
    private function getToken()
    {
        if (empty($this->token)) {
            $response = Http::acceptJson()
                ->post($this->base_url . 'payment/merchant-auth/', [
                    'merchant_id' => $this->merchant_id,
                    'merchant_key' => $this->merchant_key,
                ]);

            $result = json_decode($response->body());

            if ($response->failed()) {
                throw new \Exception($result->message ?? 'Failed to get Upay token');
            }

            $this->token = optional($result->data)->token;
        }

        return $this->token;
    }

    /**
     * Get headers for API requests
     */
    private function headers()
    {
        return [
            'Authorization' => 'UPAY ' . $this->getToken(),
            'Accept' => 'application/json'
        ];
    }

    public function make_payment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_id' => 'required|uuid'
        ]);

        if ($validator->fails()) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_400, null, $this->error_processor($validator)), 400);
        }

        $data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        if (!isset($data)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        $payer = json_decode($data['payer_information']);
        $txnId = 'TXN' . time() . rand(1000, 9999);
        $invoiceId = 'INV' . time() . rand(1000, 9999);
        $amount = (string) round($data->payment_amount, 2);
        $date = date('Y-m-d');

        $callbackUrl = route('upay.callback', ['payment_id' => $request['payment_id']]);

        try {
            // Create payment using official Upay API structure
            $upayResponse = Http::withHeaders($this->headers())
                ->post($this->base_url . 'payment/merchant-payment-init/', [
                    'date' => $date,
                    'txn_id' => $txnId,
                    'invoice_id' => $invoiceId,
                    'amount' => $amount,
                    'merchant_id' => $this->merchant_id,
                    'merchant_name' => $this->merchant_name,
                    'merchant_code' => $this->merchant_code,
                    'merchant_country_code' => 'BD',
                    'merchant_city' => $this->merchant_city,
                    'merchant_category_code' => $this->merchant_category_code,
                    'merchant_mobile' => $this->merchant_mobile,
                    'transaction_currency_code' => 'BD',
                    'redirect_url' => $callbackUrl,
                ]);

            $result = json_decode($upayResponse->body());

            if ($upayResponse->failed()) {
                throw new \Exception($result->message ?? 'Payment initialization failed');
            }

            // Store transaction details in session
            session([
                'upay_txn_id_' . $request['payment_id'] => $txnId,
                'upay_invoice_id_' . $request['payment_id'] => $invoiceId,
            ]);

            // Redirect to Upay payment gateway
            if (isset($result->data->gateway_url)) {
                return redirect()->away($result->data->gateway_url);
            }

            return redirect()->route('payment-fail');

        } catch (\Exception $e) {
            \Log::error('Upay Payment Error: ' . $e->getMessage());
            return redirect()->route('payment-fail');
        }
    }

    public function callback(Request $request)
    {
        $txnId = session('upay_txn_id_' . $request['payment_id']);
        $invoiceId = session('upay_invoice_id_' . $request['payment_id']);

        if (!$txnId) {
            return redirect()->route('payment-fail');
        }

        try {
            // Query payment status using official Upay API
            $upayResponse = Http::withHeaders($this->headers())
                ->get($this->base_url . 'payment/single-payment-status/' . $txnId . '/');

            $result = json_decode($upayResponse->body());

            if ($upayResponse->failed()) {
                throw new \Exception($result->message ?? 'Payment verification failed');
            }

            // Check if payment was successful
            if (isset($result->data->status) && strtolower($result->data->status) == 'success') {
                $this->payment::where(['id' => $request['payment_id']])->update([
                    'payment_method' => 'upay',
                    'is_paid' => 1,
                    'transaction_id' => $result->data->trx_id ?? $txnId,
                ]);

                $data = $this->payment::where(['id' => $request['payment_id']])->first();

                if (isset($data) && function_exists($data->success_hook)) {
                    call_user_func($data->success_hook, $data);
                }

                // Clear session
                session()->forget('upay_txn_id_' . $request['payment_id']);
                session()->forget('upay_invoice_id_' . $request['payment_id']);

                return $this->payment_response($data, 'success');
            }

            // Payment failed or pending
            $payment_data = $this->payment::where(['id' => $request['payment_id']])->first();
            if (isset($payment_data) && function_exists($payment_data->failure_hook)) {
                call_user_func($payment_data->failure_hook, $payment_data);
            }

            return $this->payment_response($payment_data, 'fail');

        } catch (\Exception $e) {
            \Log::error('Upay Callback Error: ' . $e->getMessage());

            $payment_data = $this->payment::where(['id' => $request['payment_id']])->first();
            if (isset($payment_data) && function_exists($payment_data->failure_hook)) {
                call_user_func($payment_data->failure_hook, $payment_data);
            }

            return $this->payment_response($payment_data, 'fail');
        }
    }
}
