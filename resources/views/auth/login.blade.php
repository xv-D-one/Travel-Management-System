<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>NursesGroup | Login</title>
  <meta name="description" content="Sign in to the NSG Transportation Management System booking portal.">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
  <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.4.1/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
  <link rel="stylesheet" href="{{ asset('css/login.css') }}">
</head>
<body>
  <div class="login_mainbg">
     <div class="container h-100">
        <div class="row h-100 justify-content-center align-items-center">
              <div class="AppForm shadow-lg">
                 <div class="row">
                    <div class="col-md-6 d-flex justify-content-center align-items-center">
                       <div class="AppFormLeft">
                          <h1>Welcome Back</h1>
                          <h4>Please Login in to continue</h4>
                          
                          @if($errors->any())
                            <div class="errer_msg" role="alert">
                              {{ $errors->first() }}
                            </div>
                          @endif

                          <form action="{{ route('login.post') }}" method="POST" novalidate>
                            @csrf
                            
                            <div class="form-group position-relative mb-4">
                              <input type="email" class="form-control border-top-0 border-right-0 border-left-0 rounded-0 shadow-none" 
                                  name="email" value="{{ old('email') }}" placeholder="Username" id="email" required autocomplete="email">
                              <i class="fa fa-user-o"></i>
                            </div>
                            
                            <div class="form-group position-relative mb-4">
                              <input type="password" class="form-control border-top-0 border-right-0 border-left-0 rounded-0 shadow-none" 
                                  name="password" placeholder="Password" id="password" required>
                              <i class="fa fa-key"></i>
                            </div>

                            <div class="form-group d-flex align-items-center mb-4" style="gap: 10px;">
                              <input type="checkbox" name="remember" id="remember" value="1" 
                                     style="width: 16px; height: 16px; accent-color: #1b5d99; cursor: pointer;">
                              <label for="remember" style="font-size: 14px; color: #747474; margin-bottom: 0; cursor: pointer;">
                                Remember me
                              </label>
                            </div>

                            <input type="submit" class="btn btn-success btn-block shadow border-0 py-2 text-uppercase" value="Login" id="btn-login"/>
                          </form>
                          
                          <a href="#" class="d-block mt-3 text-muted" style="font-size: 14px;">Forgot Password...</a>
                          
                          <p class="text-center mt-4" style="font-size: 12px; color: #747474;">
                            Demo: admin@nsg-tms.local / password
                          </p>
                       </div>
                    </div>
                    <div class="col-md-6">
                       <div class="AppFormRight position-relative d-flex justify-content-center flex-column align-items-center text-center p-5 text-white">
                          <div class="logo_login">
                             <img src="https://crm.jmta.co.uk/public/images/login/logo.png" alt="NursesGroup Logo">
                          </div>
                          <div class="login_image">
                             <img src="https://crm.jmta.co.uk/public/images/login/login-image.jpg" alt="Login Illustration">
                          </div>
                          <p>nursesgroup.co.uk</p>
                       </div>
                    </div>
                 </div>
              </div>
        </div>
     </div>
  </div>
</body>
</html>
