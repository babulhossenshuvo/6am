<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use App\Traits\Processor;
use App\Models\PaymentRequest;

class AamarpayPaymentController extends Controller
{
    use Processor;

    private $config_values;
    private $base_url;
    private $store_id;
    private $signature_key;
    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $config = $this->payment_config('aamarpay', 'payment_config');
        if (!is_null($config) && $config->mode == 'live') {
            $this->config_values = json_decode($config->live_values);
            $this->base_url = 'https://secure.aamarpay.com';
        } elseif (!is_null($config) && $config->mode == 'test') {
            $this->config_values = json_decode($config->test_values);
            $this->base_url = 'https://sandbox.aamarpay.com';
        }

        if ($config) {
            $this->store_id = $this->config_values->store_id;
            $this->signature_key = $this->config_values->signature_key;
        }

        $this->payment = $payment;
        $this->user = $user;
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
        $transactionId = 'TXN' . time() . rand(1000, 9999);
        $amount = (string) round($data->payment_amount, 2);

        $requestData = [
            'store_id' => $this->store_id,
            'tran_id' => $transactionId,
            'success_url' => route('aamarpay.success', ['payment_id' => $request['payment_id']]),
            'fail_url' => route('aamarpay.fail', ['payment_id' => $request['payment_id']]),
            'cancel_url' => route('aamarpay.cancel', ['payment_id' => $request['payment_id']]),
            'amount' => $amount,
            'currency' => 'BDT',
            'signature_key' => $this->signature_key,
            'desc' => 'Payment for Order',
            'cus_name' => $payer->name ?? 'Customer',
            'cus_email' => $payer->email ?? 'customer@example.com',
            'cus_add1' => $payer->address ?? 'Dhaka',
            'cus_add2' => '',
            'cus_city' => 'Dhaka',
            'cus_state' => 'Dhaka',
            'cus_postcode' => '1000',
            'cus_country' => 'Bangladesh',
            'cus_phone' => $payer->phone ?? '',
            'type' => 'json'
        ];

        // Store transaction ID in session
        session(['aamarpay_tran_id_' . $request['payment_id'] => $transactionId]);

        $ch = curl_init($this->base_url . '/jsonpost.php');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $requestData);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);

        if (isset($result['payment_url'])) {
            return redirect()->away($result['payment_url']);
        }

        return redirect()->route('payment-fail');
    }

    public function success(Request $request)
    {
        $transactionId = session('aamarpay_tran_id_' . $request['payment_id']);
        $merTxnId = $request->input('mer_txnid');

        if ($transactionId && $transactionId == $merTxnId) {
            // Verify transaction using Aamarpay API (as per official package)
            $verifyUrl = str_replace('https://', 'http://', $this->base_url);
            $verifyUrl .= '/api/v1/trxcheck/request.php';
            $verifyUrl .= '?request_id=' . $merTxnId;
            $verifyUrl .= '&store_id=' . $this->store_id;
            $verifyUrl .= '&signature_key=' . $this->signature_key;
            $verifyUrl .= '&type=json';

            try {
                $ch = curl_init($verifyUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
                curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

                $verifyResponse = curl_exec($ch);
                curl_close($ch);

                $verifyResult = json_decode($verifyResponse, true);

                // Check if verification was successful
                if (isset($verifyResult['status_code']) && $verifyResult['status_code'] == '2') {
                    $this->payment::where(['id' => $request['payment_id']])->update([
                        'payment_method' => 'aamarpay',
                        'is_paid' => 1,
                        'transaction_id' => $verifyResult['pg_txnid'] ?? $merTxnId,
                    ]);

                    $data = $this->payment::where(['id' => $request['payment_id']])->first();

                    if (isset($data) && function_exists($data->success_hook)) {
                        call_user_func($data->success_hook, $data);
                    }

                    session()->forget('aamarpay_tran_id_' . $request['payment_id']);

                    return $this->payment_response($data, 'success');
                }
            } catch (\Exception $e) {
                \Log::error('Aamarpay Verification Error: ' . $e->getMessage());
            }
        }

        return redirect()->route('payment-fail');
    }

    public function fail(Request $request)
    {
        $payment_data = $this->payment::where(['id' => $request['payment_id']])->first();
        if (isset($payment_data) && function_exists($payment_data->failure_hook)) {
            call_user_func($payment_data->failure_hook, $payment_data);
        }

        session()->forget('aamarpay_tran_id_' . $request['payment_id']);

        return $this->payment_response($payment_data, 'fail');
    }

    public function cancel(Request $request)
    {
        session()->forget('aamarpay_tran_id_' . $request['payment_id']);
        return redirect()->route('payment-cancel');
    }
}
