<?php

namespace App\Widgets\UploadVRMFile;

use Movim\Librairies\VRMHandler;
use Movim\Widget\Base;
use Respect\Validation\Validator;

class UploadVRMFile extends Base
{
    public function display()
    {
        $id = $this->get('id');

        if (! $id || !Validator::uuid()->isValid($id)) {
            echo json_encode(['error' => 'The UUID is not valid']);
            http_response_code(422);
            return;
        }

        if (!array_key_exists($id, $_FILES)) {
            echo json_encode(['error' => "The file doesn't exists"]);
            http_response_code(422);
            return;
        }

        $vrm = new VRMHandler;
        $fileName = $vrm->fromUpload($id);

        if (!$fileName) {
            echo json_encode(['error' => "The file doesn't exists in the cache"]);
            http_response_code(422);
        }

        header('Content-type: application/json');
        echo json_encode(['filename' => $fileName]);
    }
}
