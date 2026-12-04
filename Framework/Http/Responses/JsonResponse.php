<?php

namespace Framework\Http\Responses;

/**
 * Class JsonResponse
 *
 * Represents an HTTP response that returns data in JSON format. This class is specifically designed to simplify
 * the process of creating and sending JSON responses to clients in an API.
 *
 * @package App\Core\Responses
 */
class JsonResponse extends Response
{
    /**
     * The data to be encoded as JSON and sent in the response.
     *
     * @var mixed
     */
    private mixed $data;

    /**
     * JsonResponse constructor.
     *
     * Initializes a new instance of JsonResponse with the specified data.
     *
     * @param mixed $data The data to be returned in the JSON response. This can be an array, an object, or any other
     * type that can be converted to JSON.
     */
    public function __construct(mixed $data)
    {
        $this->data = $data;
    }

    /**
     * Generates the JSON response.
     *
     * This method sets the Content-Type header to 'application/json' and outputs the JSON-encoded data to the client.
     * It is called when the response is sent, ensuring that the data is properly formatted for JSON communication.
     *
     * Slovak characters are not escaped (readable in the browser developer tools). If the data cannot be encoded (e.g.
     * an invalid UTF-8 string from the database), an exception is thrown, so the client gets an error (500) instead
     * of an empty response with the status 200.
     *
     * @return void
     * @throws \JsonException If the data cannot be encoded to JSON.
     */
    protected function generate(): void
    {
        // Encode first: if it fails, no header has been sent yet and the error page can be shown
        $json = json_encode($this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Set the content type header to indicate that the response body will contain JSON data.
        header('Content-Type: application/json; charset=utf-8');
        echo $json;
    }
}
