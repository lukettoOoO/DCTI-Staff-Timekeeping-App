<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use OCP\Files\IRootFolder;
use OCP\IUserSession;
use OCP\IURLGenerator;

/**
 * handles extracting detailed user/file metadata and writing it to storage
 */
class UserDataService {
    private IUserSession $userSession;
    private IRootFolder $storage;
    private IURLGenerator $urlGenerator;

    /**
     * @param IUserSession $userSession
     * @param IRootFolder $storage Nextcloud virtual filesystem
     * @param IURLGenerator $urlGenerator Used for building URLs
     */
    public function __construct(
        IUserSession $userSession,
        IRootFolder $storage, // Nextcloud virtual filesystem
        IURLGenerator $urlGenerator // used for building URLs
    ) {
        $this->userSession = $userSession;
        $this->storage = $storage;
        $this->urlGenerator = $urlGenerator;
    }

    /**
     * get the absolute avatar URL for a user ID
     *
     * @param string $uid the user ID
     * @return string
     */
    private function getAvatarUrl(string $uid) : string {
		$size = 64;
		$avatarUrl = $this->urlGenerator->linkToRouteAbsolute('core.avatar.getAvatar', [
			'userId' => $uid,
			'size'   => $size
		]);
		return $avatarUrl;
	}

    /**
     * recursively traverses a folder and returns all internal file paths
     *
     * @param \OCP\Files\Folder $folder the Nextcloud folder object
     * @return string[] array of corresponding file paths
     */
    private function getAllFilePaths(\OCP\Files\Folder $folder) : array {
		$paths = [];

		try {
			$items = $folder->getDirectoryListing(); // get all items in the current folder

			foreach ($items as $item) {
				$paths[] = $item->getPath();
				// if folder, traverse recursively
				if ($item instanceof \OCP\Files\Folder) {
					$paths = array_merge($paths, $this->getAllFilePaths($item));
				}
			}
		} catch (\Exception $e) {

		}

		return $paths;
	}

    /**
     * extacts detailed user metadata and file information as a JSON string
     *
     * @param string $uid the user ID
     * @return string JSON-encoded representation of the metadata
     */
	public function getData(string $uid) : string {
		$content = [];
		
		// user data provided by the IUser interface
		$content['UserInfo']['FileCreated'] = date('Y-m-d H:i:s');
		$content['UserInfo']['UserID'] = $uid;
		$content['UserInfo']['UserName'] = $this->userSession->getUser()->getDisplayName();
		$content['UserInfo']['UserEmail'] = $this->userSession->getUser()->getEMailAddress();
		$content['UserInfo']['LastLogin'] = date('Y-m-d H:i:s', $this->userSession->getUser()->getLastLogin());
		$content['UserInfo']['FirstLogin'] = date('Y-m-d H:i:s', $this->userSession->getUser()->getFirstLogin());
		$content['UserInfo']['PasswordHash'] = $this->userSession->getUser()->getPasswordHash();
		$content['UserInfo']['Home'] = $this->userSession->getUser()->getHome(); // users home directory in the storage that will be mounted in the clients file system
		$content['UserInfo']['BackendClassName'] = $this->userSession->getUser()->getBackendClassName(); // the name of the backend that manages this user (e.g. "Database")
		//$content['UserInfo']['GetBackend'] = $this->userSession->getUser()->getBackend(); // the backend that manages this user (e.g. a database connection)
		$content['UserInfo']['CanChangeAvatar'] = $this->userSession->getUser()->canChangeAvatar();
		$content['UserInfo']['CanChangePassword'] = $this->userSession->getUser()->canChangePassword();
		$content['UserInfo']['CanChangeDisplayName'] = $this->userSession->getUser()->canChangeDisplayName();
		$content['UserInfo']['CanChangeEmail'] = $this->userSession->getUser()->canChangeEmail();
		$content['UserInfo']['IsEnabled'] = $this->userSession->getUser()->isEnabled(); // user is enabled means that the user can log in and use the system, if false the user is disabled and cannot log in or use the system
		$content['UserInfo']['EmailAdress'] = $this->userSession->getUser()->getEMailAddress();
		$content['UserInfo']['SystemEmailAdress'] = $this->userSession->getUser()->getSystemEMailAddress(); // the system email address is used for sending emails to the user (e.g. password reset emails) and is usually the same as the users email address but can be different depending on the backend implementation
		$content['UserInfo']['PrimaryEmailAdress'] = $this->userSession->getUser()->getPrimaryEMailAddress(); // the primary email address is the main email address of the user and is used for login and notifications, it can be the same as the users email address but can be different depending on the backend implementation
		$content['UserInfo']['AvatarUrl'] = $this->getAvatarUrl($uid);
		$content['UserInfo']['CloudId'] = $this->userSession->getUser()->getCloudId(); // the cloud id is a unique identifier for the user that can be used for federated sharing and other cross-instance features, it is usually in the format "user@instance" but can be different depending on the backend implementation
		$content['UserInfo']['Quota'] = $this->userSession->getUser()->getQuota(); // the quota of the user in bytes, it can be null if the backend does not support quotas	
		$content['UserInfo']['QuotaBytes'] = $this->userSession->getUser()->getQuotaBytes(); // the quota of the user in bytes, it can be null if the backend does not support quotas
		$content['UserInfo']['ManagerUids'] = $this->userSession->getUser()->getManagerUids(); // the user ids of the users that are managers of this user, it can be an empty array if the user has no managers or if the backend does not support this feature

		// user session data provided by the IUserSession interface
		//$content['SessionInfo']['User'] = $this->userSession->getUser(); // the currently authenticated user for this session, or null if the session has no active user or user is annonymous
		$content['SessionInfo']['IsLoggedIn'] = $this->userSession->isLoggedIn();
		$content['SessionInfo']['ImpersonatingUserID'] = $this->userSession->getImpersonatingUserID(); // the user id of the user that is being impersonated in this session, or null if no impersonation is active 

		// user files data provided by the IRootFolder interface
		try {
			$userFolder = $this->storage->getUserFolder($uid);
			$allPaths = $this->getAllFilePaths($userFolder);
			$fileInfo =[];
			foreach ($allPaths as $path) {
				try {
					// extracting file/folder info
					$node = $this->storage->get($path);
					
					// formatting stat()
					$statData = $node->stat();
					$formattedStat = [];
					if (is_array($statData)) {
						foreach ($statData as $key => $val) {
							if (in_array($key, ['mtime', 'atime', 'ctime']) && is_numeric($val)) {
								$formattedStat[$key] = date('Y-m-d H:i:s', (int)$val);
							} else {
								$formattedStat[$key] = $val;
							}
						}
					}

					$fileInfo[$path] = [
						'InternalPath' => $node->getInternalPath(), // the path of the file or folder relative to the mountpoint of it's storage
						'Id' => $node->getId(), // the internal file id for the file or folder, it is unique for each file and folder in the storage and can be used to reference the file or folder in other API calls
						'MTime' => date('Y-m-d H:i:s', $node->getMTime()), // the modified date of the file or folder
						'Size' => $node->getSize(), // size in bytes
						'Etag' => $node->getEtag(), // the etag of the file or folder; the etag is a string id used to detect changes to a file or folder
						'Permissions' => [
							'CanRead' => $node->isReadable(),
							'CanWrite' => $node->isUpdateable(),
							'CanDelete' => $node->isDeletable(),
							'CanCreate' => $node->isCreatable(),
						],
						'Parent' => $node->getParent() ? $node->getParent()->getInternalPath() : null, // the internal path of the parent folder, it can be null if the file or folder is in the root of the storage
						'Name' => $node->getName(),

						'Type' => $node instanceof \OCP\Files\File ? 'File' : ($node instanceof \OCP\Files\Folder ? 'Folder' : 'Unknown'),
						'Stat' => [
							'DeviceNumber' => $formattedStat['dev'],
							'InodeNumber' => $formattedStat['ino'],
							'Permissions' => $formattedStat['mode'],
							'NumberOfLinks' => $formattedStat['nlink'],
							'UserId' => $formattedStat['uid'],
							'GroupId' => $formattedStat['gid'],
							'DeviceType' => $formattedStat['rdev'],
							'LastAccessTime' => $formattedStat['atime'],
							'LastInodeChangeTime' => $formattedStat['ctime'],
							'BlockSize' => $formattedStat['blksize'] ?? null,
							'BlocksAllocated' => $formattedStat['blocks'] ?? null
						],
						'MimeType' => $node->getMimetype(),
						'Checksum' => $node instanceof \OCP\Files\File ? $node->getChecksum() : null, // the checksum of the file, can be empty or null for folders
						'StorageHashMD5' => $node instanceof \OCP\Files\File ? $node->getStorage()->hash('md5', $node->getInternalPath()) : null,
						'StorageFreeSpace' => $node->getStorage()->free_space($node->getInternalPath()),
						'IsLocal' => $node->getStorage()->isLocal(), // whether the storage of the file is local or remote, local means that the files are stored on the local filesystem of the server and can be accessed directly, remote means that the files are stored on a remote storage (e.g. S3) and can only be accessed through the storage API
						'DirectDownload' => $node->getStorage()->getDirectDownloadById((string)$node->getId()),
						'Availability' => $node->getStorage()->getAvailability(),
						'NeedsPartFile' => $node->getStorage()->needsPartFile($node->getInternalPath()),
						'Owner' => $node->getStorage()->getOwner($node->getInternalPath()),
						'IsShareable' => $node->isShareable(),
						'IsEncrypted' => $node->isEncrypted()
					];
				} catch (\Exception $e) {
					$fileInfo[$path] = ['Error' => $e->getMessage()];
				}
			}
			$content['UserFileInfo'] = $fileInfo;
		} catch (\Exception $e) {
			$content['UserFileInfo'] = ['Error getting root folder: ' . $e->getMessage()];
		}

		return json_encode($content, JSON_PRETTY_PRINT);
	}

    /**
     * saves metadata content to a 'data.json' file located within the user's root folder
     *
     * @param string $content The JSON data content to write
     * @return bool true if successful, false otherwise
     * @throws \Exception if the user is not logged in, or if storage operations fail
     */
	public function writeContentToFile(string $content): bool {
		$user = $this->userSession->getUser();
		if($user === null) {
            throw new \Exception('User not logged in!');
        }

        $userFolder = $this->storage->getUserFolder($user->getUID());

        // check if file exists and write to it if possible
        try {
            try {
                $file = $userFolder->get('data.json');
            } catch(\OCP\Files\NotFoundException $e) {
                $file = $userFolder->newFile('data.json');
            }

            // if file is not directory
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

}