<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\Files\IRootFolder;
use OCP\IUserSession;

class PageController extends Controller {
	private IUserSession $userSession;
    private IRootFolder $storage;

    public function __construct(
		string $appName, 
		IRequest $request,
		IUserSession $userSession,
		IRootFolder $storage) {
        	parent::__construct($appName, $request);
			$this->userSession = $userSession;
			$this->storage = $storage;
    }

	public function writeContentToFile($content) {
		$user = $this->userSession->getUser();
		if($user === null) {
            throw new \Exception('User not logged in!');
        }

        $userFolder = $this->storage->getUserFolder($user->getUID());

        // check if file exists and write to it if possible
        try {
            try {
                $file = $userFolder->get('myfile.txt');
            } catch(\OCP\Files\NotFoundException $e) {
                $userFolder->touch('myfile.txt');
                $file = $userFolder->newFile('myfile.txt');
            }

            // the id can be accessed by $file->getId();
            if ($file instanceof \OCP\Files\File) {
				$file->putContent($content);
				return true;
			} else {
				throw new \Exception('The input file is a directory!');
			}

			return false;

        } catch(\OCP\Files\NotPermittedException $e) {
            throw new \Exception('Cant write to file due to permissions!' . $e->getMessage());
        } catch(\Exception $e) {
			throw new \Exception('Storage error!' . $e->getMessage());
		}
    }

    #[NoCSRFRequired]
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/')]
    public function index(?string $getParameter): TemplateResponse {
		$errorMessage = '';

        if($getParameter === 'write') {
			try {
				$content = "This file was written at: " . date('Y-m-d H:i:s');
				$writeSuccess = $this->writeContentToFile($content);
				
				if($writeSuccess) {
					$getParameter = 'write_success';
				} else {
					$getParameter = 'error';
				}
			} catch (\Exception $e) {
				$getParameter = 'error';
				$errorMessage = $e->getMessage();
			}
		}
	
		return new TemplateResponse(
				$this->appName,
				'index',
				['myMessage' => $getParameter ?: '',
				'writeError' => $errorMessage]
			);
    }
}