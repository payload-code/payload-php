<?php

use PHPUnit\Framework\TestCase;
use phpmock\phpunit\PHPMock;

final class DisputeTest extends TestCase
{
    use PHPMock;

    protected $requests = [];
    protected $response;

    protected function setUp(): void
    {
        Payload\API::$api_key = 'test_key';
        Payload\API::$api_url = 'https://api.test.com';
        $this->requests = [];

        $test = $this;

        $this->getFunctionMock('Payload', 'curl_init')->expects($this->any())
            ->willReturnCallback(function ($url) use ($test) {
                $handle = 'mock_handle_' . count($test->requests);
                $test->requests[$handle] = ['url' => $url, 'options' => []];
                return $handle;
            });
        $this->getFunctionMock('Payload', 'curl_setopt')->expects($this->any())
            ->willReturnCallback(function ($handle, $option, $value) use ($test) {
                $test->requests[$handle]['options'][$option] = $value;
                return true;
            });
        $this->getFunctionMock('Payload', 'curl_exec')->expects($this->any())
            ->willReturnCallback(function () use ($test) {
                return json_encode($test->response);
            });
        $this->getFunctionMock('Payload', 'curl_getinfo')->expects($this->any())
            ->willReturn(200);
        $this->getFunctionMock('Payload', 'curl_close')->expects($this->any())
            ->willReturn(null);
    }

    protected function lastRequest()
    {
        return end($this->requests);
    }

    public function test_get_dispute_maps_nested_objects()
    {
        $this->response = [
            'object' => 'dispute',
            'id' => 'dis_get',
            'status' => 'open',
            'stages' => [['object' => 'dispute_stage', 'id' => 'dstg_1', 'type' => 'open']],
            'responses' => [
                [
                    'object' => 'dispute_response',
                    'id' => 'dres_1',
                    'attachments' => [['object' => 'dispute_attachment', 'id' => 'file_1']],
                ],
            ],
        ];

        $dispute = Payload\Dispute::get('dis_get');

        $this->assertEquals('https://api.test.com/disputes/dis_get', $this->lastRequest()['url']);
        $this->assertInstanceOf(Payload\Dispute::class, $dispute);
        $this->assertInstanceOf(Payload\DisputeStage::class, $dispute->stages[0]);
        $this->assertInstanceOf(Payload\DisputeResponse::class, $dispute->responses[0]);
        $this->assertInstanceOf(
            Payload\DisputeAttachment::class,
            $dispute->responses[0]->attachments[0]
        );
    }

    public function test_forfeit_via_update()
    {
        $this->response = ['object' => 'dispute', 'id' => 'dis_forfeit', 'status' => 'open'];
        $dispute = Payload\Dispute::get('dis_forfeit');

        $this->response = ['object' => 'dispute', 'id' => 'dis_forfeit', 'status' => 'forfeited'];
        $result = $dispute->update(['status' => 'forfeited']);

        $request = $this->lastRequest();
        $this->assertEquals('https://api.test.com/disputes/dis_forfeit', $request['url']);
        $this->assertEquals('PUT', $request['options'][CURLOPT_CUSTOMREQUEST]);
        $this->assertEquals(
            ['status' => 'forfeited'],
            json_decode($request['options'][CURLOPT_POSTFIELDS], true)
        );
        $this->assertEquals('forfeited', $result->status);
    }

    public function test_create_dispute_response_with_attachment()
    {
        $this->response = ['object' => 'dispute_response', 'id' => 'dres_new'];
        $file = ['filename' => 'receipt.pdf', 'data_uri' => 'data:application/pdf;base64,JVBERi0='];

        $response = Payload\DisputeResponse::create([
            'dispute_id' => 'dis_1',
            'attachments' => [['file' => $file]],
        ]);

        $request = $this->lastRequest();
        $this->assertEquals('https://api.test.com/dispute_responses', $request['url']);
        $this->assertEquals('POST', $request['options'][CURLOPT_CUSTOMREQUEST]);
        $this->assertEquals(
            ['dispute_id' => 'dis_1', 'attachments' => [['file' => $file]]],
            json_decode($request['options'][CURLOPT_POSTFIELDS], true)
        );
        $this->assertInstanceOf(Payload\DisputeResponse::class, $response);
    }

    public function test_list_dispute_stages_endpoint()
    {
        $this->response = ['object' => 'list', 'values' => []];

        Payload\DisputeStage::filter_by(['dispute_id' => 'dis_1'])->all();

        $this->assertStringStartsWith(
            'https://api.test.com/dispute_stages?',
            $this->lastRequest()['url']
        );
    }
}
