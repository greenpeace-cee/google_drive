<?php
namespace Civi\Api4\Action\GoogleDriveFile;

use Civi\Api4\File;
use Civi\Api4\Generic\BasicCreateAction;
use Civi\Api4\Utils\GoogleDriveTrait;

class Create extends BasicCreateAction {
  use GoogleDriveTrait;

  protected function writeRecord($item) {
    $content = $this->getContent($item);
    $service = $this->getDriveService($item);
    $fileMetadata = new \Google\Service\Drive\DriveFile([
      'name' => $item['name'],
      'parents' => $item['parents'],
    ]);
    $file = $service->files->create($fileMetadata, [
      'data' => $content,
      'mimeType' => $item['mime_type'],
      'uploadType' => 'multipart',
      'fields' => 'id,webViewLink,webContentLink',
    ]);
    $this->addFileToResponse($file, $item);
    return $item;
  }

  private function getContent(array $item): string {
    $content = NULL;
    if (!empty($item['file_id'])) {
      $file = File::get($this->getCheckPermissions())
        ->addSelect('content')
        ->addWhere('id', '=', $item['file_id'])
        ->execute()
        ->first();
      if ($file === NULL) {
        throw new \CRM_Core_Exception("File {$item['file_id']} does not exist");
      }
      if ($file['content'] === NULL) {
        throw new \CRM_Core_Exception("File {$item['file_id']} is missing on disk");
      }
      $content = $file['content'];
    }
    elseif (!empty($item['file_base64'])) {
      $content = base64_decode($item['file_base64']);
    }
    if (empty($content)) {
      throw new \CRM_Core_Exception('No file provided');
    }
    return $content;
  }

}
