<?php
require_once 'config.php';

class User {
    private $db;
    private $table = 'users';
    
    public function __construct() {
        $database = new Database();
        $this->db = $database->conn;
    }
    
    // تسجيل مستخدم جديد
    public function register($data, $file) {
        // التحقق من وجود البريد الإلكتروني مسبقاً
        $checkEmail = $this->db->prepare("SELECT id FROM {$this->table} WHERE email = ?");
        $checkEmail->bind_param("s", $data['email']);
        $checkEmail->execute();
        $checkEmail->store_result();
        
        if ($checkEmail->num_rows > 0) {
            return "Email already exists!";
        }
        
        // معالجة صورة الملف الشخصي
        $profileImage = $this->uploadImage($file);
        if (!$profileImage) {
            return "Invalid image file. Only JPG allowed!";
        }
        
        // تشفير كلمة المرور
        $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
        
        // إدخال المستخدم في قاعدة البيانات
        $stmt = $this->db->prepare("INSERT INTO {$this->table} (first_name, last_name, email, password, gender, address, mobile, alternative_mobile, profile_image, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssssss", $data['first_name'], $data['last_name'], $data['email'], $hashedPassword, $data['gender'], $data['address'], $data['mobile'], $data['alternative_mobile'], $profileImage, $data['role']);
        
        if ($stmt->execute()) {
            return true;
        } else {
            return "Error: " . $stmt->error;
        }
    }
    
    // تسجيل الدخول
    public function login($email, $password) {
        $stmt = $this->db->prepare("SELECT id, first_name, last_name, email, password, role, profile_image FROM {$this->table} WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['profile_image'] = $user['profile_image'];
                
                return true;
            } else {
                return "Invalid password!";
            }
        } else {
            return "Email not found!";
        }
    }
    
    // عرض جميع المستخدمين (للمسؤول فقط)
    public function getAllUsers() {
        if ($_SESSION['user_role'] != 'admin') {
            return false;
        }
        
        $result = $this->db->query("SELECT * FROM {$this->table}");
        return $result->fetch_all(MYSQLI_ASSOC);
    }
    
    // عرض مستخدم واحد
    public function getUser($id) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_assoc();
    }
    
    // تحديث بيانات المستخدم
    public function updateUser($id, $data, $file = null) {
        // التحقق من صلاحية المستخدم للتعديل
        if ($_SESSION['user_role'] != 'admin' && $_SESSION['user_id'] != $id) {
            return "You are not authorized to update this user!";
        }
        
        $updateQuery = "UPDATE {$this->table} SET first_name = ?, last_name = ?, gender = ?, address = ?, mobile = ?, alternative_mobile = ?";
        $params = array($data['first_name'], $data['last_name'], $data['gender'], $data['address'], $data['mobile'], $data['alternative_mobile']);
        $types = "ssssss";
        
        // إذا تم رفع صورة جديدة
        if ($file && $file['profile_image']['size'] > 0) {
            $profileImage = $this->uploadImage($file);
            if (!$profileImage) {
                return "Invalid image file. Only JPG allowed!";
            }
            
            // حذف الصورة القديمة
            $oldImage = $this->getUser($id)['profile_image'];
            if ($oldImage && file_exists($oldImage)) {
                unlink($oldImage);
            }
            
            $updateQuery .= ", profile_image = ?";
            $params[] = $profileImage;
            $types .= "s";
        }
        
        $updateQuery .= " WHERE id = ?";
        $params[] = $id;
        $types .= "i";
        
        $stmt = $this->db->prepare($updateQuery);
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            return true;
        } else {
            return "Error: " . $stmt->error;
        }
    }
    
    // حذف مستخدم
    public function deleteUser($id) {
        // فقط المسؤول يمكنه الحذف ولا يمكن للمستخدم حذف نفسه
        if ($_SESSION['user_role'] != 'admin') {
            return "Only admin can delete users!";
        }
        
        if ($_SESSION['user_id'] == $id) {
            return "You cannot delete your own account!";
        }
        
        // حذف صورة المستخدم
        $user = $this->getUser($id);
        if ($user['profile_image'] && file_exists($user['profile_image'])) {
            unlink($user['profile_image']);
        }
        
        $stmt = $this->db->prepare("DELETE FROM {$this->table} WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            return true;
        } else {
            return "Error: " . $stmt->error;
        }
    }
    
    // رفع الصورة
    private function uploadImage($file) {
        $targetDir = "uploads/";
        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        
        $fileName = time() . '_' . basename($file['profile_image']['name']);
        $targetFile = $targetDir . $fileName;
        $imageFileType = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
        
        // التحقق من أن الملف صورة
        $check = getimagesize($file['profile_image']['tmp_name']);
        if ($check === false) {
            return false;
        }
        
        // التحقق من أن الملف من نوع JPG
        if ($imageFileType != "jpg" && $imageFileType != "jpeg") {
            return false;
        }
        
        // رفع الملف
        if (move_uploaded_file($file['profile_image']['tmp_name'], $targetFile)) {
            return $targetFile;
        } else {
            return false;
        }
    }
    
    // تسجيل الخروج
    public function logout() {
        session_destroy();
        header("Location: login.php");
        exit();
    }
}
?>